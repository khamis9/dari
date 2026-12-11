<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * For the clients and contacts of one building (property_id), or personal: for one client (client_id).
 *
 * @property int $id
 * @property int|null $property_id
 * @property int|null $client_id
 * @property string $title
 * @property string $body
 * @property Carbon $announcement_date
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['property_id', 'client_id', 'title', 'body', 'announcement_date'])]
class Announcement extends Model
{
    /** Photos per announcement, gallery, before and after together. */
    public const MAX_PHOTOS = 6;

    /**
     * Deleting an announcement deletes its photos, the files once the deletion is committed.
     */
    protected static function booted(): void
    {
        static::deleting(function (Announcement $announcement): void {
            $paths = $announcement->photos()->pluck('path')->all();
            $announcement->photos()->delete();

            DB::afterCommit(fn () => Storage::disk(AnnouncementPhoto::DISK)->delete($paths));
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'announcement_date' => 'date',
        ];
    }

    /**
     * What a client may read: announcements of the buildings where they own a unit, and their own
     * personal ones.
     *
     * @param  Builder<Announcement>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $client): void
    {
        $query->where(fn (Builder $q) => $q
            ->where('client_id', $client->id)
            ->orWhereIn('property_id', $client->properties()->whereNotNull('building_id')->select('building_id')));
    }

    /**
     * What a building contact may read: the announcements of their buildings (never personal ones).
     *
     * @param  Builder<Announcement>  $query
     */
    #[Scope]
    protected function forContact(Builder $query, User $contact): void
    {
        $query->whereIn('property_id', Property::query()->contactFor($contact)->select('id'));
    }

    public function isPersonal(): bool
    {
        return $this->client_id !== null;
    }

    /**
     * Announced in the last 7 days (the manager's days, Beirut time): gets the gold "New" chip.
     */
    public function isNew(): bool
    {
        return $this->announcement_date->toDateString() >= now('Asia/Beirut')->subDays(7)->toDateString();
    }

    /** The photo a phone notification shows: the first of the gallery, else of before, else of after. */
    public function firstPhoto(): ?AnnouncementPhoto
    {
        $photos = $this->photos()->get();

        foreach (AnnouncementPhoto::KINDS as $kind) {
            if ($photo = $photos->firstWhere('kind', $kind)) {
                return $photo;
            }
        }

        return null;
    }

    /**
     * The building it is for.
     *
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    /**
     * @return HasMany<AnnouncementPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(AnnouncementPhoto::class)->orderBy('position')->orderBy('id');
    }
}
