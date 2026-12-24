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

class SurpriseController extends Controller
{
    /**
     * Итоги года и подарок
     */
    public function index(YearSummary $summary): View
    {
        $user = auth()->user() ?? abort(403, __('main.not_authorized'));
        $year = $this->year();
        $isOpen = $this->isOpen($year);

        // Босс может посмотреть страницу и вне сезона, подарка в ней тогда нет
        if (! $isOpen && ! isAdmin(User::BOSS)) {
            abort(403, __('surprise::surprise.date_receipt'));
        }

        $summaryYear = $isOpen ? $year - 1 : now()->year;

        return view('surprise::index', [
            'user'     => $user,
            'year'     => $summaryYear,
            'summary'  => $summary->get($user, $summaryYear),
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
        $year = $this->year();

        if (! $user = auth()->user()) {
            abort(403, __('main.not_authorized'));
        }

        if (! $this->isOpen($year)) {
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
            'year'   => $year,
            'point'  => plural($point, setting('scorename')),
            'money'  => plural($money, setting('moneyname')),
            'rating' => $rating,
        ]));

        return redirect()->route('surprise')
            ->with('success', __('surprise::surprise.success_received'));
    }

    /**
     * Наступающий год: с 29 декабря — уже следующий
     */
    private function year(): int
    {
        return now()->addDays(3)->year;
    }

    /**
     * Подарок открыт по третье января включительно, дальше сезон закрыт
     */
    private function isOpen(int $year): bool
    {
        return now()->lte(now()->setDate($year, 1, 3)->endOfDay());
    }
}
