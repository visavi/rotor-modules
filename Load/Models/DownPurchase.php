<?php

declare(strict_types=1);

namespace Modules\Load\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Покупка платной загрузки
 *
 * @property int             $id
 * @property int             $down_id
 * @property int             $user_id
 * @property int             $author_id
 * @property int             $price
 * @property int             $income
 * @property CarbonImmutable $created_at
 * @property-read Down|null $down
 * @property-read User      $user
 * @property-read User      $author
 */
class DownPurchase extends Model
{
    /**
     * The name of the "updated at" column.
     */
    public const ?string UPDATED_AT = null;

    /**
     * The attributes that aren't mass assignable.
     */
    protected $guarded = [];

    /**
     * Возвращает загрузку, null — её уже удалили
     */
    public function down(): BelongsTo
    {
        return $this->belongsTo(Down::class, 'down_id');
    }

    /**
     * Возвращает покупателя
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withDefault();
    }

    /**
     * Возвращает автора, получившего деньги
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id')->withDefault();
    }
}
