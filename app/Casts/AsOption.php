<?php

namespace App\Casts;

use App\Enums\OptionList;
use App\Models\Option;
use App\Support\Options;
use BackedEnum;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\SerializesCastableAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * A column holding an option's code, read as the option: AsOption::class.':region'. Set with the option, its
 * code or the enum case of one the app came with. In arrays and JSON it stays the code.
 *
 * @implements CastsAttributes<Option|null, Option|BackedEnum|string|null>
 */
class AsOption implements CastsAttributes, SerializesCastableAttributes
{
    /** Always the current names: options can be renamed while a model is in memory. */
    public bool $withoutObjectCaching = true;

    private OptionList $list;

    public function __construct(string $list)
    {
        $this->list = OptionList::from($list);
    }

    public function get(Model $model, string $key, mixed $value, array $attributes): ?Option
    {
        return $value === null || $value === '' ? null : Options::get($this->list, (string) $value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value instanceof Option || $value instanceof BackedEnum ? (string) $value->value : $value;
    }

    public function serialize(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value instanceof Option ? $value->value : $value;
    }
}
