<?php

namespace Modules\Reaction\Tests\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Reaction\Models\Reaction;

/**
 * @extends Factory<Reaction>
 */
class ReactionFactory extends Factory
{
    protected $model = Reaction::class;

    public function definition(): array
    {
        return [
            'emoji'  => '🐸',
            'price'  => 0,
            'sort'   => 0,
            'active' => true,
        ];
    }
}
