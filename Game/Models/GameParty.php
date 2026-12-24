<?php

declare(strict_types=1);

namespace Modules\Game\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Незаконченные партии игрока: ключ — игра, значение — её состояние
 *
 * @property int                       $id
 * @property int                       $user_id
 * @property array<string, mixed>|null $data
 * @property CarbonImmutable           $updated_at
 */
class GameParty extends Model
{
    public const ?string CREATED_AT = null;

    /**
     * Игры, партия которых длится несколько запросов
     */
    public const array GAMES = ['miner', 'highlow', 'blackjack', 'baccarat', 'guess', 'safe'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'user_id' => 'int',
            'data'    => 'array',
        ];
    }
}
