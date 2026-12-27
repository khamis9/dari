<?php

namespace Database\Factories;

use App\Enums\OptionList;
use App\Enums\PropertyType;
use App\Enums\Region;
use App\Models\Property;
use App\Models\User;
use App\Support\Options;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Property>
 */
class PropertyFactory extends Factory
{
    /**
     * A building, by default.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => PropertyType::Building,
            'name' => fake()->company(),
            'region' => Region::Beirut,
            'location' => fake()->streetAddress(),
            'notes' => fake()->optional()->sentence(),
        ];
    }

    /** A unit of $building (an apartment unless $type says otherwise). */
    public function unitOf(Property $building, ?User $owner = null, PropertyType $type = PropertyType::Apartment): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => $type,
            'building_id' => $building->id,
            'owner_id' => $owner?->id,
            'name' => fake()->unique()->bothify('#?'),
            'region' => null,
            'location' => null,
            'floor' => fake()->numberBetween(0, 9),
            'area' => '100.00',
            'notes' => null,
        ]);
    }

    /** A property outside any building, managed directly for $owner. */
    public function standalone(User $owner, PropertyType $type = PropertyType::Villa): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => $type,
            'owner_id' => $owner->id,
            'name' => Options::get(OptionList::PropertyType, $type)->label().' '.fake()->city(),
            'area' => '250.00',
        ]);
    }
}
