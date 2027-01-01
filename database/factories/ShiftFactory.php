<?php

namespace Database\Factories;

use App\Models\Shift;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Shift>
 */
class ShiftFactory extends Factory
{
    protected $model = Shift::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->numerify('SHIFT-####'),
            'name' => fake()->words(2, true),
            'clock_in_time' => '08:00:00',
            'clock_out_time' => '17:00:00',
            'break_minutes' => 60,
            'late_tolerance_minutes' => 0,
            'early_leave_tolerance_minutes' => 0,
            'is_overnight' => false,
            'is_active' => true,
        ];
    }
}
