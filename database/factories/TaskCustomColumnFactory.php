<?php

namespace Database\Factories;

use App\Actions\Imports\ImportWorkflow;
use App\Models\TaskCustomColumn;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaskCustomColumn>
 */
class TaskCustomColumnFactory extends Factory
{
    public function definition(): array
    {
        $name = 'Synthetic '.fake()->unique()->word();

        return ['name' => $name, 'normalized_name' => ImportWorkflow::normalize($name), 'is_active' => true, 'created_by' => User::factory()];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
