<?php

declare(strict_types=1);

namespace Modules\Surprise\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Surprise\Models\Surprise;
use Modules\Surprise\Services\YearSummary;
use Modules\Surprise\Support\Season;

class SurpriseController extends Controller
{
    /**
     * Итоги года и подарок
     */
    public function index(YearSummary $summary): View
    {
        $user = auth()->user() ?? abort(403, __('main.not_authorized'));
        $year = Season::year();
        $isOpen = Season::isOpen();

        // Босс может посмотреть страницу и вне сезона, подарка в ней тогда нет
        if (! $isOpen && ! isAdmin(User::BOSS)) {
            abort(403, __('surprise::surprise.date_receipt'));
        }

        return view('surprise::index', [
            'user'     => $user,
            'year'     => $year - 1,
            'summary'  => $summary->get($user, $year - 1),
            'age'      => (int) $user->created_at->diffInYears(now()),
            'isOpen'   => $isOpen,
            'surprise' => $isOpen ? Surprise::query()->where('user_id', $user->id)->where('year', $year)->first() : null,
        ]);
    }

    /**
     * Получение новогоднего подарка
     */
    public function store(): RedirectResponse
    {
        $money = mt_rand(10000, 50000);
        $point = mt_rand(150, 250);
        $rating = mt_rand(3, 10);
        $year = Season::year();

        if (! $user = auth()->user()) {
            abort(403, __('main.not_authorized'));
        }

        if (! Season::isOpen()) {
            abort(403, __('surprise::surprise.date_receipt'));
        }

        // Дальше по очереди: одновременные запросы получали подарок каждый
        $point = DB::transaction(function () use ($user, $year, $money, $point, $rating): int {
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
                'gift'    => ['money' => $money, 'point' => $point, 'rating' => $rating],
            ]);

            return $point;
        });

        $user->sendMessage(null, __('surprise::surprise.notice_text', [
            'greeting' => Season::greeting(),
            'point'    => plural($point, setting('scorename')),
            'money'    => plural($money, setting('moneyname')),
            'rating'   => $rating,
        ]));

        return redirect()->route('surprise')
            ->with('success', __('surprise::surprise.success_received'));
    }
}
