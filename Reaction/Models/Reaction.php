<?php

declare(strict_types=1);

namespace Modules\Reaction\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Class Reaction
 *
 * @property int    $id
 * @property string $emoji
 * @property int    $price
 * @property int    $sort
 * @property bool   $active
 */
class Reaction extends Model
{
    /** @use HasFactory<\Modules\Reaction\Tests\Factories\ReactionFactory> */
    use HasFactory;

    /**
     * Indicates if the model should be timestamped.
     */
    public $timestamps = false;

    /**
     * The attributes that aren't mass assignable.
     */
    protected $guarded = [];

    /**
     * Get the attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'price'  => 'int',
            'sort'   => 'int',
            'active' => 'bool',
        ];
    }

    /**
     * Сбрасывает кеш набора при любом изменении
     */
    protected static function booted(): void
    {
        static::saved(static fn () => clearCache('reactions'));
        static::deleted(static fn () => clearCache('reactions'));
    }

    /**
     * Весь набор из кеша, включая выключенные: их уже поставленные реакции видны
     *
     * @return array<int, array{id: int, emoji: string, price: int, active: bool}>
     */
    public static function catalog(): array
    {
        return cache()->rememberForever('reactions', static fn (): array => self::query()
            ->orderBy('sort')
            ->orderBy('id')
            ->get()
            ->mapWithKeys(static fn (self $reaction): array => [
                $reaction->id => $reaction->only(['id', 'emoji', 'price', 'active']),
            ])
            ->all());
    }

    /**
     * Удаляет реакцию вместе с поставленными
     */
    public function delete(): ?bool
    {
        return DB::transaction(function (): ?bool {
            ReactionVote::query()->where('reaction_id', $this->id)->delete();

            return parent::delete();
        });
    }
}
