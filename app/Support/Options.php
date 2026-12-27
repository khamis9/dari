<?php

namespace App\Support;

use App\Enums\OptionList;
use App\Enums\PropertyType;
use App\Models\Option;
use BackedEnum;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The options of every list (App\Models\Option), read from the database once per request.
 */
final class Options
{
    /** @var array<string, array<string, Option>>|null list => code => option, in order */
    private ?array $lists = null;

    /** The options changed: read them again. */
    public static function flush(): void
    {
        app(self::class)->lists = null;
    }

    /** @return array<string, Option> */
    private static function of(OptionList $list): array
    {
        $options = app(self::class);

        if ($options->lists === null) {
            $options->lists = [];

            $all = Option::query()->orderBy('position')->orderBy('id')->get()
                ->sortBy(fn (Option $o): int => $o->governorate()?->order() ?? 0);

            foreach ($all as $option) {
                $options->lists[$option->list->value][$option->value] = $option;
            }
        }

        return $options->lists[$list->value] ?? [];
    }

    public static function find(OptionList $list, BackedEnum|string|null $value): ?Option
    {
        $value = $value instanceof BackedEnum ? (string) $value->value : $value;

        // Buildings are apart from the list: never renamed, hidden or offered for a unit.
        if ($list === OptionList::PropertyType && $value === PropertyType::Building->value) {
            return self::named($list, $value);
        }

        return $value === null ? null : (self::of($list)[$value] ?? null);
    }

    /** As find(), but a code without an option (which nothing in the app can cause) is shown as it is. */
    public static function get(OptionList $list, BackedEnum|string $value): Option
    {
        return self::find($list, $value) ?? self::named($list, $value instanceof BackedEnum ? (string) $value->value : $value);
    }

    private static function named(OptionList $list, string $value): Option
    {
        return new Option(['list' => $list, 'value' => $value]);
    }

    /**
     * A whole list in order, hidden options included; of one service type with $parent.
     *
     * @return Collection<int, Option>
     */
    public static function all(OptionList $list, ?string $parent = null): Collection
    {
        return collect(self::of($list))
            ->when($parent !== null, fn (Collection $all) => $all->where('parent', $parent))
            ->values();
    }

    /**
     * What a form offers: the visible ones, and $current (what the record has now) even when it is hidden.
     *
     * @return Collection<int, Option>
     */
    public static function visible(OptionList $list, ?string $parent = null, ?string $current = null): Collection
    {
        return self::all($list, $parent)
            ->filter(fn (Option $o): bool => ! $o->isHidden() || $o->value === $current)
            ->values();
    }

    /**
     * What a filter offers: the visible ones, and hidden ones some record still has.
     *
     * @return Collection<int, Option>
     */
    public static function filterable(OptionList $list): Collection
    {
        $all = self::all($list);
        $used = $all->contains(fn (Option $o): bool => $o->isHidden()) ? self::usage($list) : [];

        return $all->filter(fn (Option $o): bool => ! $o->isHidden() || isset($used[$o->value]))->values();
    }

    /**
     * The types a unit, or else a standalone property, can be given.
     *
     * @return Collection<int, Option>
     */
    public static function propertyTypes(bool $unit, ?string $current = null): Collection
    {
        return self::visible(OptionList::PropertyType, current: $current)
            ->filter(fn (Option $o): bool => ($unit ? $o->for_units : $o->for_standalone) || $o->value === $current)
            ->values();
    }

    /**
     * How many records have each option of a managed list.
     *
     * @return array<string, int>
     */
    public static function usage(OptionList $list): array
    {
        if (($uses = $list->uses()) === null) {
            return [];
        }

        return DB::table($uses[0])->whereNotNull($uses[1])
            ->groupBy($uses[1])->selectRaw("{$uses[1]} as value, count(*) as total")
            ->pluck('total', 'value')->map(fn (mixed $total): int => (int) $total)->all();
    }

    /**
     * The name of a fixed option. $default is the one the app came with; while it is not renamed, a place with
     * its own wording ("Submitted requests", "Yearly") shows that $variant instead.
     */
    public static function label(OptionList $list, string $value, string $default, ?string $variant = null): string
    {
        $name = self::find($list, $value)?->label() ?? $default;

        return $name === $default ? ($variant ?? $default) : $name;
    }

    /**
     * The codes of the options whose name, in either language, contains $word.
     *
     * @return list<string>
     */
    public static function matching(OptionList $list, string $word): array
    {
        $word = mb_strtolower($word);

        return self::all($list)
            ->filter(fn (Option $o): bool => str_contains(mb_strtolower($o->name_en."\n".$o->name_ar), $word))
            ->map(fn (Option $o): string => $o->value)->values()->all();
    }
}
