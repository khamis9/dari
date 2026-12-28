<?php

namespace App\Models;

use App\Casts\AsOption;
use App\Enums\OptionList;
use App\Enums\PropertyType;
use App\Support\Locales;
use App\Support\Options;
use Database\Factories\PropertyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * A property a client owns and the company manages. Three kinds:
 * - a building (type building): holds units, has expenses split across them, announcements and contacts;
 * - a unit of a building (building_id set): an apartment, a commercial unit or another type allowed for units,
 *   charged its share;
 * - a standalone property (no building): an apartment, chalet, villa or any type allowed for them, managed
 *   directly, with its own expenses (charged in full), charges and payments.
 * Its type, region, cadastral area and neighborhood are options admins manage (App\Models\Option).
 *
 * @property int $id
 * @property Option $type
 * @property int|null $building_id
 * @property int|null $owner_id The client who owns it (never set on a building).
 * @property string $name Building name, unit number ("3B") or standalone label.
 * @property Option|null $region Units: see effectiveRegion().
 * @property string|null $location
 * @property Option|null $cadastral_area المنطقة العقارية. Units: see effectiveCadastralArea().
 * @property Option|null $neighborhood الحي. Units: see effectiveNeighborhood().
 * @property bool $for_sale Units and standalone properties; admins only, never shown to anyone else.
 * @property int|null $asking_price_cents Optional, only while for sale.
 * @property string|null $cadastral_plot عقار
 * @property string|null $cadastral_section القسم
 * @property string|null $cadastral_block بلوك
 * @property int|null $floor
 * @property string|null $area Square metres, 2 decimals. Always set on units.
 * @property string|null $photo_path
 * @property string|null $notes
 * @property int|null $concierge_id
 * @property int|null $representative_id The building responsible appointed by the company: a client who owns a unit in it.
 * @property int|null $union_responsible_id The building responsible of the owners' union: a client or not.
 * @property bool $union_sees_accounts Whether that one may see the building's accounts, read only.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'type', 'building_id', 'owner_id', 'name', 'region', 'location',
    'cadastral_plot', 'cadastral_section', 'cadastral_block', 'floor', 'area', 'photo_path', 'notes',
    'cadastral_area', 'neighborhood', 'for_sale', 'asking_price_cents',
])]
// Admins only: never in an array or JSON of a property (which could reach a client's browser).
#[Hidden(['for_sale', 'asking_price_cents'])]
class Property extends Model
{
    /** @use HasFactory<PropertyFactory> */
    use HasFactory;

    /** Largest photo upload, in kilobytes. */
    public const PHOTO_MAX_KB = 5120;

    /**
     * Announcements, maintenance requests and services are deleted one by one, so their files go too. A unit that
     * changes hands or goes takes its building's representative role with it if that client owns nothing else there.
     */
    protected static function booted(): void
    {
        static::deleting(function (Property $property): void {
            $property->announcements()->get()->each->delete();
            $property->maintenanceRequests()->get()->each->delete();
            $property->services()->get()->each->delete();
        });

        static::saved(function (Property $property): void {
            if ($property->building_id !== null && $property->wasChanged('owner_id')) {
                $property->building?->dropRepresentativeIfNotAClient();
            }
        });

        static::deleted(fn (Property $property) => $property->building?->dropRepresentativeIfNotAClient());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => AsOption::class.':property_type',
            'region' => AsOption::class.':region',
            'cadastral_area' => AsOption::class.':cadastral_area',
            'neighborhood' => AsOption::class.':neighborhood',
            'floor' => 'integer',
            'area' => 'decimal:2',
            'for_sale' => 'boolean',
            'asking_price_cents' => 'integer',
            'union_sees_accounts' => 'boolean',
        ];
    }

    /**
     * A property photo: a real JPEG, PNG or WebP image (type sniffed from the content, not the
     * file name; never SVG, which can carry scripts), at most 5 MB. The dimensions check makes
     * PHP actually read the image, so a renamed non-image fails.
     *
     * @return list<string>
     */
    public static function photoRules(): array
    {
        return [
            'nullable',
            'file',
            'mimes:jpg,jpeg,png,webp',
            'mimetypes:image/jpeg,image/png,image/webp',
            'dimensions:min_width=1,min_height=1,max_width=12000,max_height=12000',
            'max:'.self::PHOTO_MAX_KB,
        ];
    }

    /**
     * Plain messages for photoRules() on $field (a wildcard like "uploads.gallery.*" works too):
     * the limit in MB, not "5120 kilobytes", and no field names.
     *
     * @return array<string, string>
     */
    public static function photoMessages(string $field = 'photo'): array
    {
        $type = __('Choose a JPEG, PNG or WebP photo.');

        return [
            "{$field}.max" => __('This photo is too large: :mb MB at most.', ['mb' => self::PHOTO_MAX_KB / 1024]),
            "{$field}.mimes" => $type,
            "{$field}.mimetypes" => $type,
            "{$field}.file" => __('This photo could not be uploaded. Try again, or choose a smaller photo.'),
            "{$field}.uploaded" => __('This photo could not be uploaded. Try again, or choose a smaller photo.'),
            "{$field}.dimensions" => __('This photo could not be read. Choose another one.'),
        ];
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? Storage::disk('public')->url($this->photo_path) : null;
    }

    /**
     * "120.50" -> "120.5", "95.00" -> "95".
     */
    public static function formatArea(string|float|int $area): string
    {
        return rtrim(rtrim(number_format((float) $area, 2, '.', ''), '0'), '.');
    }

    /**
     * For display, with thousands separators: "1240.00" -> "1,240", "120.50" -> "120.5".
     */
    public static function displayArea(string|float|int $area): string
    {
        $formatted = number_format((float) $area, 2, '.', ',');

        return str_contains($formatted, '.') ? rtrim(rtrim($formatted, '0'), '.') : $formatted;
    }

    /**
     * An area ("120.5", "120.50", 95) in integer hundredths of a m2 (12050, 9500), without floats.
     */
    public static function areaUnits(string|int|float $area): int
    {
        $area = is_string($area) ? trim($area) : number_format((float) $area, 2, '.', '');

        if (preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $area, $m) !== 1) {
            throw new InvalidArgumentException("Not an area: {$area}");
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
    }

    /**
     * Integer hundredths of a m2 back to the decimal(…, 2) string the database stores: 12050 -> "120.50".
     */
    public static function unitsToArea(int $units): string
    {
        return intdiv($units, 100).'.'.str_pad((string) ($units % 100), 2, '0', STR_PAD_LEFT);
    }

    public function isBuilding(): bool
    {
        // Null when only some columns were loaded.
        return $this->type?->equals(PropertyType::Building) === true;
    }

    /** A unit inside a building. */
    public function isUnit(): bool
    {
        return $this->building_id !== null;
    }

    /** Neither a building nor in one: managed directly for its client. */
    public function isStandalone(): bool
    {
        return $this->building_id === null && ! $this->isBuilding();
    }

    /** Units take their building's region. */
    public function effectiveRegion(): ?Option
    {
        return $this->isUnit() ? $this->building?->region : $this->region;
    }

    /** Units take their building's location. */
    public function effectiveLocation(): ?string
    {
        return $this->isUnit() ? $this->building?->location : $this->location;
    }

    /** Units take their building's cadastral area. */
    public function effectiveCadastralArea(): ?Option
    {
        return $this->isUnit() ? $this->building?->cadastral_area : $this->cadastral_area;
    }

    /** Units take their building's neighborhood. */
    public function effectiveNeighborhood(): ?Option
    {
        return $this->isUnit() ? $this->building?->neighborhood : $this->neighborhood;
    }

    /**
     * How a client or a message names it: "Apartment 3B" for a unit, the name for anything else.
     */
    public function label(): string
    {
        if (! $this->isUnit()) {
            return $this->name;
        }

        // A left-to-right mark keeps "3B" in one piece after the Arabic word (without it: "3 … B").
        $name = Locales::isRtl() ? "\u{200E}{$this->name}" : $this->name;

        return self::unitLabel($this->type->value, $name);
    }

    /**
     * A unit's type and number: "Apartment 3B", "Commercial unit 2", or for a type that was added or renamed its
     * own name, "Office 3B". $texts: another wording of the first two (notifications).
     *
     * @param  array{apartment: string, commercial: string}  $texts
     */
    public static function unitLabel(string $type, string $name, array $texts = ['apartment' => 'Apartment :name', 'commercial' => 'Commercial unit :name']): string
    {
        $own = self::ownTypeName($type);

        return match (true) {
            $own !== null => $own.' '.$name,
            $type === PropertyType::Commercial->value => __($texts['commercial'], ['name' => $name]),
            default => __($texts['apartment'], ['name' => $name]),
        };
    }

    /** The name a unit's type goes by, or null for an apartment or commercial unit under its original name. */
    public static function ownTypeName(string $type, ?string $locale = null): ?string
    {
        $name = Options::find(OptionList::PropertyType, $type)?->label($locale);

        return match ($type) {
            PropertyType::Apartment->value => $name === __('Apartment', [], $locale) ? null : $name,
            PropertyType::Commercial->value => $name === __('Commercial', [], $locale) ? null : $name,
            // Its type was deleted since (an old notification).
            default => $name ?? (string) __('Unit', [], $locale),
        };
    }

    /** With its building: "Sahat Residence · Apartment 3B", or just the name of a standalone property. */
    public function fullLabel(): string
    {
        return $this->isUnit() ? $this->building->name.' · '.$this->label() : $this->label();
    }

    /** The cadastral number, as one line: "عقار 1234 / القسم 5 / بلوك 2", or null when none is known. */
    public function cadastralNumber(): ?string
    {
        $parts = array_filter([
            $this->cadastral_plot !== null && $this->cadastral_plot !== '' ? __('Plot :value', ['value' => $this->cadastral_plot]) : null,
            $this->cadastral_section !== null && $this->cadastral_section !== '' ? __('Section :value', ['value' => $this->cadastral_section]) : null,
            $this->cadastral_block !== null && $this->cadastral_block !== '' ? __('Block :value', ['value' => $this->cadastral_block]) : null,
        ]);

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /**
     * Balance in cents = sum(charges) - sum(payments). Uses withSum() totals when they were loaded
     * (null when the property has none: that is 0, not a reason to query again).
     */
    public function balanceCents(): int
    {
        $charges = array_key_exists('charges_sum_amount_cents', $this->attributes)
            ? $this->attributes['charges_sum_amount_cents']
            : $this->charges()->sum('amount_cents');

        $payments = array_key_exists('payments_sum_amount_cents', $this->attributes)
            ? $this->attributes['payments_sum_amount_cents']
            : $this->payments()->sum('amount_cents');

        return (int) $charges - (int) $payments;
    }

    /**
     * Charges, payments, leases and services already done or paid keep a property's money history: it cannot be
     * deleted while it has any.
     */
    public function hasMoneyHistory(): bool
    {
        return $this->charges()->exists() || $this->payments()->exists() || $this->leases()->exists()
            || $this->services()->whereHas('items', fn (Builder $items) => $items->whereNotNull('done_on'))->exists();
    }

    /**
     * A building's representative must own one of its units: once they no longer do, they are not
     * the representative any more (they keep their client access to anything else they own).
     */
    public function dropRepresentativeIfNotAClient(): void
    {
        if ($this->representative_id === null) {
            return;
        }

        if (! $this->units()->where('owner_id', $this->representative_id)->exists()) {
            $this->forceFill(['representative_id' => null])->save();
        }
    }

    /**
     * What these properties owe together; a credit does not reduce what others owe. Load them with withSum() of
     * their charges and payments.
     *
     * @param  iterable<Property>  $properties
     */
    public static function dueCents(iterable $properties): int
    {
        return (int) collect($properties)->sum(fn (Property $property): int => max(0, $property->balanceCents()));
    }

    /** Whether $user is this building's responsible from the owners' union. */
    public function hasUnionResponsible(User $user): bool
    {
        return $this->isBuilding() && $this->union_responsible_id === $user->id;
    }

    /**
     * Whether $user, as its owners' union responsible, may see the building's accounts: its expenses, payments and
     * what each unit owes. The admin turns it on, per building.
     */
    public function showsAccountsTo(User $user): bool
    {
        return $this->hasUnionResponsible($user) && $this->union_sees_accounts === true;
    }

    /**
     * Whether $user is one of this building's contacts: its concierge or one of its two responsibles.
     */
    public function hasContact(User $user): bool
    {
        return $this->isBuilding() && in_array($user->id, [$this->concierge_id, $this->representative_id, $this->union_responsible_id], true);
    }

    /**
     * @param  Builder<Property>  $query
     */
    #[Scope]
    protected function buildings(Builder $query): void
    {
        $query->where('type', PropertyType::Building->value);
    }

    /**
     * Neither a building nor a unit.
     *
     * @param  Builder<Property>  $query
     */
    #[Scope]
    protected function standalone(Builder $query): void
    {
        $query->whereNull('building_id')->where('type', '!=', PropertyType::Building->value);
    }

    /**
     * What can be charged and paid: units and standalone properties, never a building.
     *
     * @param  Builder<Property>  $query
     */
    #[Scope]
    protected function chargeable(Builder $query): void
    {
        $query->where('type', '!=', PropertyType::Building->value);
    }

    /**
     * The top of the property grid: buildings and standalone properties.
     *
     * @param  Builder<Property>  $query
     */
    #[Scope]
    protected function topLevel(Builder $query): void
    {
        $query->whereNull('building_id');
    }

    /**
     * Buildings where $user is the concierge or one of the two responsibles.
     *
     * @param  Builder<Property>  $query
     */
    #[Scope]
    protected function contactFor(Builder $query, User $user): void
    {
        $query->where('type', PropertyType::Building->value)
            ->where(fn (Builder $q) => $q->where('concierge_id', $user->id)->orWhere('representative_id', $user->id)->orWhere('union_responsible_id', $user->id));
    }

    /**
     * Where $user may ask for maintenance: a client's own properties, the buildings $user is a contact of (with
     * their units), a tenant's rented properties.
     *
     * @param  Builder<Property>  $query
     */
    #[Scope]
    protected function reportableBy(Builder $query, User $user): void
    {
        if ($user->isTenant()) {
            $query->whereIn('id', $user->leases()->current()->select('property_id'));

            return;
        }

        if (! $user->canBeBuildingContact()) {
            $query->whereRaw('1 = 0');

            return;
        }

        $buildings = fn () => Property::query()->contactFor($user)->select('id');

        $query->where(fn (Builder $q) => $q
            ->whereIn('id', $buildings())
            ->orWhereIn('building_id', $buildings())
            ->when($user->isClient(), fn (Builder $own) => $own->orWhere('owner_id', $user->id)));
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Property::class, 'building_id');
    }

    /**
     * @return HasMany<Property, $this>
     */
    public function units(): HasMany
    {
        return $this->hasMany(Property::class, 'building_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function concierge(): BelongsTo
    {
        return $this->belongsTo(User::class, 'concierge_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function representative(): BelongsTo
    {
        return $this->belongsTo(User::class, 'representative_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function unionResponsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'union_responsible_id');
    }

    /**
     * @return HasMany<Charge, $this>
     */
    public function charges(): HasMany
    {
        return $this->hasMany(Charge::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * A building's shared expenses, or a standalone property's (or a unit's yearly fees).
     *
     * @return HasMany<Expense, $this>
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /**
     * Its leases when the company rents it out for its client, renewals included.
     *
     * @return HasMany<Lease, $this>
     */
    public function leases(): HasMany
    {
        return $this->hasMany(Lease::class);
    }

    /**
     * Rent collected for it, from all its leases.
     *
     * @return HasManyThrough<RentPayment, Lease, $this>
     */
    public function rentPayments(): HasManyThrough
    {
        return $this->hasManyThrough(RentPayment::class, Lease::class);
    }

    /**
     * @return HasMany<MaintenanceRequest, $this>
     */
    public function maintenanceRequests(): HasMany
    {
        return $this->hasMany(MaintenanceRequest::class);
    }

    /**
     * Services the company does for it (a building's, not its units').
     *
     * @return HasMany<Service, $this>
     */
    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    /**
     * @return HasMany<Announcement, $this>
     */
    public function announcements(): HasMany
    {
        return $this->hasMany(Announcement::class);
    }
}
