<?php

namespace Database\Factories;

use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<School> */
class SchoolFactory extends Factory
{
    protected $model = School::class;

    public function definition(): array
    {
        $name = fake()->unique()->randomElement([
            'Greenfield', 'Royal Crest', 'Bright Stars', 'Kings Heritage', 'Unity', 'Excel Height',
            'Lilies', 'Crown Jewel', 'Grace Land', 'Pinnacle', 'Treasure Field', 'Golden Gate',
        ]).' '.fake()->randomElement(['Academy', 'Schools', 'International School', 'College']);

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'plan' => 'plus',
            'status' => School::STATUS_ACTIVE,
            'email' => fake()->safeEmail(),
            'phone' => '+234'.fake()->numerify('80########'),
            'primary_colour' => '#1e3a8a',
            'secondary_colour' => '#f59e0b',
            'setup_fee_status' => 'paid',
        ];
    }
}
