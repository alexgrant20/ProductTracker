<?php

namespace Database\Factories;

use App\Models\OptionGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OptionGroup>
 */
class OptionGroupFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(fn (OptionGroup $group) => $group->options()->create([
            'name' => 'Normal', 'is_default' => true,
        ]));
    }
}
