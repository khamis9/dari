<?php

namespace App\Models;

use App\Casts\AsOption;
use App\Enums\MaintenancePriority;
use App\Enums\MaintenanceStatus;
use App\Notifications\Admin\NewMaintenanceRequest;
use App\Notifications\MaintenanceStatusChanged;
use App\Support\Locales;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Something to fix in a property: a unit, a standalone property, or a building's common areas. Sent by a
 * client, a tenant, a concierge or a building responsible; followed up by the admin, who alone sees
 * the notes and the cost. The cost can be charged once, as an expense (expense_id).
 *
 * @property int $id
 * @property int $property_id
 * @property int|null $requester_id
 * @property Option $category
 * @property MaintenancePriority $priority
 * @property string $description
 * @property MaintenanceStatus $status
 * @property string|null $assigned_to Staff or an outside provider, free text.
 * @property string|null $notes
 * @property int|null $cost_cents USD, integer cents.
 * @property int|null $expense_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['property_id', 'requester_id', 'category', 'priority', 'description', 'status', 'assigned_to', 'notes', 'cost_cents'])]
class MaintenanceRequest extends Model
{
    /** Photos of each kind: sent with the request, before, after. */
    public const MAX_PHOTOS = 6;

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'submitted', 'priority' => 'normal'];

    /**
     * Deleting a request (with its property) deletes its notifications and its photos, the files once the
     * deletion is committed.
     */
    protected static function booted(): void
    {
        static::deleting(function (MaintenanceRequest $request): void {
            MaintenanceStatusChanged::forgetFor($request);
            NewMaintenanceRequest::forgetFor($request);

            $paths = $request->photos()->pluck('path')->all();
            $request->photos()->delete();

            DB::afterCommit(fn () => Storage::disk(MaintenancePhoto::DISK)->delete($paths));
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => AsOption::class.':maintenance_category',
            'priority' => MaintenancePriority::class,
            'status' => MaintenanceStatus::class,
            'cost_cents' => 'integer',
        ];
    }

    /**
     * What someone other than the admin may see:
     * - the requests they sent;
     * - a client: those about the properties they own, whoever sent them, and about the common areas of the
     *   buildings where the company appointed them responsible (never another client's unit);
     * - a concierge, or an owners' union responsible: everything in their buildings, units included.
     *
     * @param  Builder<MaintenanceRequest>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        $query->where(function (Builder $q) use ($user): void {
            $q->where('requester_id', $user->id);

            if ($user->isClient()) {
                $q->orWhereIn('property_id', Property::query()->select('id')
                    ->where(fn (Builder $p) => $p->where('owner_id', $user->id)->orWhere('representative_id', $user->id)));
            }

            if ($user->isConcierge()) {
                $q->orWhereIn('property_id', Property::query()->select('id')->reportableBy($user));
            }

            if ($user->isClient() || $user->isUnionResponsible()) {
                $q->orWhereIn('property_id', Property::query()->select('id')->where(fn (Builder $p) => $p
                    ->where('union_responsible_id', $user->id)
                    ->orWhereIn('building_id', $user->responsibleBuildings()->select('id'))));
            }
        });
    }

    /**
     * @param  Builder<MaintenanceRequest>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereIn('status', MaintenanceStatus::open());
    }

    /**
     * "Sahat Residence · Apartment 3B", "Villa Faqra" or "Sahat Residence · Common areas".
     * In Arabic with invisible direction marks, so it reads from the right and "3B" is not turned into "B3".
     */
    public static function placeLabel(Property $property): string
    {
        $rtl = Locales::dir() === 'rtl';

        $label = match (true) {
            $property->isBuilding() => $property->name.' · '.__('Common areas'),
            $property->isUnit() && $rtl => $property->building->name.' · '.str_replace($property->name, "\u{200E}".$property->name, $property->label()),
            default => $property->fullLabel(),
        };

        return $rtl && ! $property->isStandalone() ? "\u{200F}".$label : $label;
    }

    /** The building it is about, or that its unit is in; null for a standalone property. */
    public function building(): ?Property
    {
        return $this->property->isBuilding() ? $this->property : $this->property->building;
    }

    /**
     * What the person who sent it is, here: a client is named as the owners' union responsible in the buildings they are
     * responsible for, except for their own unit. Null once their account was deleted.
     */
    public function requesterRole(): ?string
    {
        $requester = $this->requester;

        return match (true) {
            $requester === null => null,
            $requester->isTenant() => __('Tenant'),
            $requester->isConcierge() => __('Building keeper'),
            $requester->isUnionResponsible(),
            $this->building()?->union_responsible_id === $requester->id && $this->property->owner_id !== $requester->id => __('Building responsible, owners\' union'),
            default => __('Client'),
        };
    }

    /** Whether the cost is known and was not charged yet. */
    public function canBeCharged(): bool
    {
        return $this->cost_cents !== null && $this->expense_id === null;
    }

    /**
     * Store new photos of one kind, after those it has.
     *
     * @param  iterable<UploadedFile>  $files
     */
    public function addPhotos(string $kind, iterable $files): void
    {
        $position = (int) $this->photos()->max('position');

        foreach ($files as $file) {
            // store() names the file with a random hash and the extension of its real (sniffed) type.
            $path = $file->store(MaintenancePhoto::FOLDER, MaintenancePhoto::DISK);
            $this->photos()->create(['kind' => $kind, 'path' => $path, 'position' => ++$position]);
        }
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    /**
     * @return BelongsTo<Expense, $this>
     */
    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    /**
     * @return HasMany<MaintenancePhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(MaintenancePhoto::class)->orderBy('position')->orderBy('id');
    }
}
