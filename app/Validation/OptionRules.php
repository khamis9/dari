<?php

namespace App\Validation;

use App\Enums\Governorate;
use App\Enums\OptionList;
use App\Enums\PropertyType;
use App\Models\Option;
use App\Support\Options;
use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * An option as an admin types it, on the Options page or in a form's "Add option": both names, a region's
 * governorate, and where a property type can be used.
 */
final class OptionRules
{
    public const USES = ['standalone', 'units', 'both'];

    /** Long enough for "Transfer of ownership", short enough for a chip or a phone's picker. */
    private const MAX = 80;

    /**
     * @param  array<string, mixed>  $input  name_en, name_ar, plural_en, plural_ar, group, use
     * @param  list<string>  $uses  what may be chosen for a property type
     * @return array<string, mixed> the columns to save
     *
     * @throws ValidationException
     */
    public static function check(OptionList $list, array $input, ?string $parent = null, ?Option $option = null, array $uses = self::USES): array
    {
        $input = array_map(fn (mixed $text): string => is_scalar($text) ? Str::squish((string) $text) : '', $input);

        $rules = [];
        foreach (['en', 'ar'] as $locale) {
            $rules["name_{$locale}"] = ['required', 'string', 'max:'.self::MAX, self::notTaken($list, $locale, $parent, $option)];
        }

        if (! $list->isManaged()) {
            return Validator::make($input, $rules, [], self::names())->validate();
        }

        if ($list === OptionList::PropertyType) {
            // Units start as apartments: that type stays allowed for them.
            $uses = $option?->equals(PropertyType::Apartment) ? ['units', 'both'] : $uses;
            $rules += [
                'plural_en' => ['nullable', 'string', 'max:'.self::MAX],
                'plural_ar' => ['nullable', 'string', 'max:'.self::MAX],
                'use' => ['required', Rule::in($uses)],
            ];
        }

        if ($list === OptionList::Region) {
            $rules['group'] = ['required', Rule::enum(Governorate::class)];
        }

        $data = Validator::make($input, $rules, ['group.required' => __('Choose a governorate.')], self::names())->validate();

        if ($list === OptionList::PropertyType) {
            $data['for_standalone'] = $data['use'] !== 'units';
            $data['for_units'] = $data['use'] !== 'standalone';
            $data['plural_en'] = ($data['plural_en'] ?? '') ?: null;
            $data['plural_ar'] = ($data['plural_ar'] ?? '') ?: null;
            unset($data['use']);
        }

        return $data;
    }

    /** Two options of one list with the same name could not be told apart. */
    private static function notTaken(OptionList $list, string $locale, ?string $parent, ?Option $except): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($list, $locale, $parent, $except): void {
            $others = Options::all($list, $parent);

            if ($list === OptionList::PropertyType) {
                $others->push(Options::get($list, PropertyType::Building));
            }

            $same = $others->first(fn (Option $o): bool => $o->value !== $except?->value
                && mb_strtolower($o->isBuilding() ? $o->label($locale) : (string) $o->{"name_{$locale}"}) === mb_strtolower((string) $value));

            if ($same !== null) {
                $fail($same->isHidden()
                    ? __('This name is in the list already, but hidden. Show it again in Settings > Options.')
                    : __('This name is in the list already.'));
            }
        };
    }

    /** @return array<string, string> */
    private static function names(): array
    {
        return [
            'name_en' => __('English name'),
            'name_ar' => __('Arabic name'),
            'plural_en' => __('English plural'),
            'plural_ar' => __('Arabic plural'),
            'group' => __('Governorate'),
            'use' => __('Where it can be used'),
        ];
    }
}
