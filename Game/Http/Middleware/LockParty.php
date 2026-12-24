<?php

declare(strict_types=1);

namespace Modules\Game\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Modules\Game\Models\GameParty;
use Symfony\Component\HttpFoundation\Response;

class LockParty
{
    /**
     * Ходы игрока идут по одному, а партия берётся из базы
     *
     * Сессия читается до блокировки и целиком перезаписывается любой открытой страницей:
     * параллельные запросы получали выигрыш несколько раз, а законченная партия возвращалась.
     * Контроллеры по-прежнему работают с сессией — сюда она приходит уже с партией из базы
     */
    public function handle(Request $request, Closure $next): Response
    {
        $userId = (int) auth()->id();
        $session = $request->session();

        // Строка заводится до транзакции: INSERT IGNORE по готовой строке берёт разделяемую
        // блокировку, и два хода сразу ждали бы друг друга до ошибки deadlock
        $isNew = GameParty::query()->where('user_id', $userId)->doesntExist()
            && GameParty::query()->insertOrIgnore(['user_id' => $userId, 'updated_at' => now()]);

        return DB::transaction(static function () use ($request, $next, $userId, $session, $isNew): Response {
            $party = GameParty::query()->where('user_id', $userId)->lockForUpdate()->firstOrFail();

            // Партия, начатая до обновления модуля, переходит в базу из сессии
            // Соседний запрос мог успеть сделать ставку, пока этот ждал блокировку
            if (! $isNew || $party->data !== null) {
                $session->forget(GameParty::GAMES);
                $session->put($party->data ?? []);
            }

            $response = $next($request);

            $party->update(['data' => Arr::only($session->all(), GameParty::GAMES) ?: null]);

            return $response;
        });
    }
}
