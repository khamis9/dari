<?php

namespace App\Livewire\Concerns;

use App\Enums\OptionList;
use App\Models\Option;
use App\Validation\OptionRules;
use Illuminate\Validation\ValidationException;

/**
 * "Add option" at the bottom of a form's pickers (x-picker's :add), for admins: the option is added to its list
 * and chosen, and the rest of the form stays as it was typed.
 */
trait AddsOptions
{
    /**
     * The fields that can add an option: field => its list, the service type it goes under (sub-types) and what a
     * property type may be used for here, so the new option always fits the form.
     *
     * @return array<string, array{list: OptionList, parent?: string, uses?: list<string>}>
     */
    abstract protected function addableOptions(): array;

    /**
     * @param  array<string, mixed>  $input
     * @return array{value: string}|array{errors: array<string, string>}
     */
    public function addOption(string $field, array $input): array
    {
        $this->authorize('create', Option::class);

        $to = $this->addableOptions()[$field] ?? abort(404);
        $parent = $to['parent'] ?? null;

        try {
            $data = OptionRules::check($to['list'], $input, $parent, uses: $to['uses'] ?? OptionRules::USES);
        } catch (ValidationException $e) {
            return ['errors' => array_map(fn (array $messages): string => $messages[0], $e->errors())];
        }

        $option = Option::add($to['list'], $data, $parent);

        $this->{$field} = $option->value;
        $this->resetErrorBag($field);
        $this->optionAdded($field);

        return ['value' => $option->value];
    }

    /** For a form where one choice changes another. */
    protected function optionAdded(string $field): void {}
}
