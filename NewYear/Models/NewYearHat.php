<?php

declare(strict_types=1);

namespace Modules\NewYear\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Шапка на аватаре, если пользователь выбрал не обычную
 *
 * @property int    $user_id
 * @property string $hat
 */
class NewYearHat extends Model
{
    /**
     * Шапка тех, кто ничего не выбирал: в таблице их нет
     */
    public const string DEFAULT = 'santa';

    public const array HATS = ['santa', 'blue', 'elf', 'knit', 'ushanka', 'none'];

    private const string CACHE_KEY = 'new_year_hats';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    /**
     * Шапка пользователя
     */
    public static function of(User $user): string
    {
        return self::query()->find($user->id)->hat ?? self::DEFAULT;
    }

    /**
     * Сохраняет выбор пользователя
     */
    public static function choose(User $user, string $hat): void
    {
        if ($hat === self::DEFAULT) {
            self::query()->whereKey($user->id)->delete();
        } else {
            self::query()->updateOrCreate(['user_id' => $user->id], ['hat' => $hat]);
        }

        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Выбранные шапки [логин строчными => шапка]
     *
     * @return array<string, string>
     */
    public static function byLogin(): array
    {
        return Cache::remember(self::CACHE_KEY, 600, static fn (): array => self::query()
            ->join('users', 'users.id', '=', 'new_year_hats.user_id')
            ->pluck('new_year_hats.hat', 'users.login')
            ->mapWithKeys(static fn (string $hat, int|string $login): array => [mb_strtolower((string) $login) => $hat])
            ->all());
    }
}
