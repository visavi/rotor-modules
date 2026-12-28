<?php

declare(strict_types=1);

namespace Modules\Payment\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Lang;
use Modules\Payment\Services\YooKassaService;

/**
 * Class Order
 *
 * @property int             $id
 * @property int             $user_id
 * @property string          $type
 * @property int             $amount
 * @property string          $currency
 * @property string          $token
 * @property string          $payment_id
 * @property string          $status
 * @property string          $email
 * @property string          $description
 * @property string|null     $payment_url
 * @property array           $data
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class Order extends Model
{
    /** @use HasFactory<\Modules\Payment\Tests\Factories\OrderFactory> */
    use HasFactory;

    public const string TYPE_ADVERT = 'advert';

    public const string TYPE_BALANCE = 'balance';

    public const string TYPE_CARD = 'card';

    public const string TYPE_STATUS = 'status';

    public const string TYPE_COLOR = 'color';

    /** Покупки оформления: тип совпадает с колонкой пользователя */
    public const array APPEARANCE_TYPES = [self::TYPE_STATUS, self::TYPE_COLOR];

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
            'user_id' => 'int',
            'data'    => 'array',
        ];
    }

    /**
     * Возвращает связь пользователя
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withDefault();
    }

    /**
     * Можно ли продолжить оплату: заказ не оплачен, а страница оплаты ещё жива
     */
    public function isPayable(): bool
    {
        return $this->status === YooKassaService::PENDING
            && $this->payment_url
            && $this->created_at->addSeconds((int) config('payment.confirmation_ttl'))->isFuture();
    }

    /**
     * Название вида заказа
     */
    public function typeName(): string
    {
        return __('payment::payments.types.' . $this->type);
    }

    /**
     * Get the status name.
     */
    public function statusName(): string
    {
        $key = 'payment::payments.statuses.' . $this->status;

        // Статус приходит от YooKassa: новый, которого нет в переводах, показываем как есть
        return Lang::has($key) ? __($key) : (string) $this->status;
    }

    /**
     * Get the status message.
     */
    public function statusMessage(): array
    {
        return match ($this->status) {
            YooKassaService::SUCCEEDED => [
                'style'   => 'text-success',
                'title'   => __('payment::payments.title_success'),
                'message' => __('payment::payments.message_success'),
            ],
            YooKassaService::PENDING,
            YooKassaService::WAITING_FOR_CAPTURE => [
                'style'   => 'text-warning',
                'title'   => __('payment::payments.title_pending'),
                'message' => __('payment::payments.message_pending'),
            ],
            default => [
                'style'   => 'text-danger',
                'title'   => __('payment::payments.title_error'),
                'message' => __('payment::payments.message_error'),
            ],
        };
    }
}
