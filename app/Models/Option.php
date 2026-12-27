<?php

namespace App\Models;

use App\Enums\Governorate;
use App\Enums\OptionList;
use App\Enums\PropertyType;
use App\Enums\ServiceType;
use App\Support\Locales;
use App\Support\Options;
use BackedEnum;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One choice of a list (App\Enums\OptionList), named in English and Arabic. Records hold its value, a code that
 * never changes, so renaming it renames it everywhere. Read through App\Support\Options.
 *
 * @property int $id
 * @property OptionList $list
 * @property string $value
 * @property string|null $parent A sub-type's service type.
 * @property string|null $group A region's governorate.
 * @property string|null $name_en One of the two is missing only on areas and neighborhoods typed before the lists.
 * @property string|null $name_ar
 * @property string|null $plural_en Property types: the name of the home filter.
 * @property string|null $plural_ar
 * @property bool $for_standalone Property types: offered for standalone properties.
 * @property bool $for_units Property types: offered for units in a building.
 * @property int $position
 * @property Carbon|null $hidden_at Hidden: not offered any more; records that have it keep it.
 */
#[Fillable(['list', 'value', 'parent', 'group', 'name_en', 'name_ar', 'plural_en', 'plural_ar', 'for_standalone', 'for_units', 'position'])]
class Option extends Model
{
    protected static function booted(): void
    {
        static::saved(fn () => Options::flush());
        static::deleted(fn () => Options::flush());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'list' => OptionList::class,
            'for_standalone' => 'boolean',
            'for_units' => 'boolean',
            'position' => 'integer',
            'hidden_at' => 'datetime',
        ];
    }

    /**
     * Add an option at the end of its list, from what OptionRules checked. A new service type also gets an
     * "Other" sub-type, so a service of that type can be added at once.
     *
     * @param  array<string, mixed>  $data
     */
    public static function add(OptionList $list, array $data, ?string $parent = null): self
    {
        return DB::transaction(function () use ($list, $data, $parent): self {
            $siblings = self::query()->where('list', $list)->where('parent', $parent);
            $code = 'x'.Str::lower(Str::random(8));

            $option = self::create([
                ...$data,
                'list' => $list,
                'value' => $parent === null ? $code : "{$parent}.{$code}",
                'parent' => $parent,
                'position' => (int) $siblings->max('position') + 1,
            ]);

            if ($list === OptionList::ServiceType) {
                self::create([
                    'list' => OptionList::ServiceSubtype,
                    'value' => "{$code}.other",
                    'parent' => $code,
                    'name_en' => __('Other (category)', [], 'en'),
                    'name_ar' => __('Other (category)', [], 'ar'),
                    'position' => 1,
                ]);
            }

            return $option;
        });
    }

    /** Whether it is this one: an enum case, a code or another option. (is() is Eloquent's.) */
    public function equals(BackedEnum|string|self|null $other): bool
    {
        return $other !== null && $this->value === (is_string($other) ? $other : (string) $other->value);
    }

    public function isBuilding(): bool
    {
        return $this->list === OptionList::PropertyType && $this->equals(PropertyType::Building);
    }

    /** Its name in a language (the current one); in the other one while it is missing. */
    public function label(?string $locale = null): string
    {
        if ($this->isBuilding()) {
            return __('Building', [], $locale);
        }

        [$name, $other] = $this->isArabic($locale) ? [$this->name_ar, $this->name_en] : [$this->name_en, $this->name_ar];

        return $name ?? $other ?? $this->value;
    }

    /** For the home filters: "Villas", or its name when it has no plural. */
    public function pluralLabel(): string
    {
        if ($this->isBuilding()) {
            return __('Buildings');
        }

        return ($this->isArabic() ? $this->plural_ar : $this->plural_en) ?? $this->label();
    }

    private function isArabic(?string $locale = null): bool
    {
        return ($locale ?? app()->getLocale()) === 'ar';
    }

    /** The language it has no name in yet, or null. */
    public function missingLocale(): ?string
    {
        return match (null) {
            $this->name_en => 'en',
            $this->name_ar => 'ar',
            default => null,
        };
    }

    /** An x-icon name: a service type's or a maintenance category's. */
    public function icon(): string
    {
        return match ($this->list) {
            OptionList::MaintenanceCategory => match ($this->value) {
                'electrical' => 'bolt',
                'sanitary' => 'drop',
                'other' => 'note',
                default => 'wrench',
            },
            default => match ($this->value) {
                ServiceType::Maintenance->value => 'wrench',
                ServiceType::Renovation->value => 'brush',
                ServiceType::FollowUp->value => 'receipt',
                ServiceType::Caring->value => 'sparkle',
                ServiceType::Marketing->value => 'megaphone',
                ServiceType::Legal->value => 'scale',
                default => 'briefcase',
            },
        };
    }

    /** A sub-type's service type. */
    public function type(): self
    {
        return Options::get(OptionList::ServiceType, $this->parent ?? Str::before($this->value, '.'));
    }

    /** "Other": the service then needs a title of its own. */
    public function isOther(): bool
    {
        return str_ends_with($this->value, '.other');
    }

    /** A service type paid by the company on the client's behalf: recorded as "paid", reminded, charged by default. */
    public function isPayment(): bool
    {
        return $this->list === OptionList::ServiceType && $this->equals(ServiceType::FollowUp);
    }

    public function isHidden(): bool
    {
        return $this->hidden_at !== null;
    }

    public function isProtected(): bool
    {
        return ! $this->list->isManaged() || in_array($this->value, $this->list->protectedValues(), true);
    }

    /** Where a property type can be used: standalone, units or both. */
    public function usableFor(): string
    {
        return match (true) {
            $this->for_standalone && $this->for_units => 'both',
            $this->for_units => 'units',
            default => 'standalone',
        };
    }

    public function governorate(): ?Governorate
    {
        return $this->group === null ? null : Governorate::tryFrom($this->group);
    }

    /** Whether any record has it. */
    public function inUse(): bool
    {
        if (($uses = $this->list->uses()) === null) {
            return true;
        }

        return DB::table($uses[0])->where($uses[1], $this->value)->exists();
    }

    /** It is the only one its forms could still offer. */
    private function isLastVisible(): bool
    {
        return $this->list->isRequired() && ! $this->isHidden()
            && Options::visible($this->list, $this->parent)->count() === 1;
    }

    public function canBeHidden(): bool
    {
        return ! $this->isProtected() && ! $this->isLastVisible();
    }

    public function canBeDeleted(): bool
    {
        return $this->canBeHidden() && ! $this->inUse();
    }

    /** With a service type go its sub-types: none is used, or it would be too. */
    public function remove(): void
    {
        DB::transaction(function (): void {
            if ($this->list === OptionList::ServiceType) {
                self::query()->where('list', OptionList::ServiceSubtype)->where('parent', $this->value)->delete();
            }

            $this->delete();
        });
    }

    /**
     * The options it is ordered with: its list's, its service type's or its governorate's.
     *
     * @return Collection<int, self>
     */
    public function siblings(): Collection
    {
        return Options::all($this->list, $this->parent)->where('group', $this->group)->values();
    }

    /** Move it to a place among its siblings, counted from 0. */
    public function moveTo(int $place): void
    {
        $order = $this->siblings()->reject(fn (self $o): bool => $o->id === $this->id)->values();
        $order->splice(max(0, min($place, $order->count())), 0, [$this]);

        DB::transaction(function () use ($order): void {
            foreach ($order->values() as $i => $option) {
                self::query()->whereKey($option->id)->update(['position' => $i + 1]);
            }
        });

        Options::flush();
    }

    /**
     * For x-picker: found by either language's name.
     *
     * @return array{value: string, label: string, group: string|null, search: string}
     */
    public function toPicker(): array
    {
        return [
            'value' => $this->value,
            'label' => $this->label(),
            'group' => $this->governorate()?->label(),
            'search' => $this->label(Locales::other()),
        ];
    }
}
