<?php

declare(strict_types=1);

namespace Modules\Surprise\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Modules\Surprise\Models\Surprise;

class SurpriseController extends Controller
{
    /**
     * Получение новогоднего подарка
     */
    public function index(): RedirectResponse
    {
        $money = mt_rand(10000, 50000);
        $point = mt_rand(150, 250);
        $rating = mt_rand(3, 10);
        $year = now()->addDays(3)->format('Y');

        if (! $user = auth()->user()) {
            abort(403, __('main.not_authorized'));
        }

        // Подарок открыт по третье января включительно, дальше сезон закрыт
        if (now()->gt(now()->setDate((int) $year, 1, 3)->endOfDay())) {
            abort(403, __('surprise::surprise.date_receipt'));
        }

        // Дальше по очереди: одновременные запросы получали подарок каждый
        $text = DB::transaction(function () use ($user, $year, $money, $point, $rating): string {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);

            $existSurprise = Surprise::query()
                ->where('user_id', $user->id)
                ->where('year', $year)
                ->first();

            if ($existSurprise) {
                abort(403, __('surprise::surprise.already_received'));
            }

            if ($user->point >= 50) {
                $user->increment('point', $point);
            } else {
                $point = 0;
            }

            $user->increment('money', $money);
            $user->increment('posrating', $rating);
            $user->update(['rating' => $user->posrating - $user->negrating]);

            // Фиксируем выдачу за этот год — иначе проверка existSurprise всегда пуста
            Surprise::query()->create([
                'user_id' => $user->id,
                'year'    => $year,
            ]);

            return __('surprise::surprise.notice_text', [
                'year'   => $year,
                'point'  => plural($point, setting('scorename')),
                'money'  => plural($money, setting('moneyname')),
                'rating' => $rating,
            ]);
        });

        $user->sendMessage(null, $text);

        return redirect('/')
            ->with('success', __('surprise::surprise.success_received'));
    }
}
