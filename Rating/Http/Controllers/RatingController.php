<?php

declare(strict_types=1);

namespace Modules\Rating\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Flood;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Rating\Http\Requests\RatingRequest;
use Modules\Rating\Models\Rating;
use Modules\Rating\Services\RatingService;

class RatingController extends Controller
{
    /**
     * Изменение рейтинга
     */
    public function index(string $login, Request $request, #[CurrentUser] User $me): View
    {
        $user = $this->recipient($me, $login);
        $vote = $request->input('vote');

        return view('rating::index', compact('user', 'vote'));
    }

    /**
     * Сохранение голоса
     */
    public function store(string $login, RatingRequest $request, Flood $flood, #[CurrentUser] User $me): RedirectResponse
    {
        $user = $this->recipient($me, $login);
        $vote = $request->input('vote');
        $text = $request->string('text')->value();

        // Блокировка строки получателя: голоса за него идут по очереди — двойная отправка формы
        // упирается в повторную проверку, а счётчики считаются от свежих значений, а не от прочитанных до чужого голоса
        $user = DB::transaction(function () use ($me, $user, $vote, $text): User {
            $recipient = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($this->voted($me, $recipient)) {
                abort(403, __('rating::ratings.reputation_already_changed'));
            }

            Rating::query()->create([
                'user_id'      => $me->id,
                'recipient_id' => $recipient->id,
                'text'         => $text,
                'vote'         => $vote === 'plus' ? '+' : '-',
            ]);

            $recipient->increment($vote === 'plus' ? 'posrating' : 'negrating');
            $recipient->update(['rating' => $recipient->posrating - $recipient->negrating]);

            return $recipient;
        });

        $message = textNotice('rating', ['login' => $me->login, 'rating' => $user->rating, 'comment' => $text, 'vote' => __('main.' . $vote)]);
        $user->sendMessage(null, $message);
        $flood->saveState();

        return redirect('users/' . $user->login)
            ->with('success', __('rating::ratings.reputation_success_changed'));
    }

    /**
     *  Полученные голоса
     */
    public function received(string $login): View
    {
        $user = User::findByLoginOrFail($login);

        $ratings = Rating::query()
            ->where('recipient_id', $user->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->with('user')
            ->paginate(setting('ratinglist'));

        return view('rating::rathistory', compact('ratings', 'user'));
    }

    /**
     *  Отданные голоса
     */
    public function gave(string $login): View
    {
        $user = User::findByLoginOrFail($login);

        $ratings = Rating::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->with('recipient')
            ->paginate(setting('ratinglist'));

        return view('rating::rathistory_gave', compact('ratings', 'user'));
    }

    /**
     *  Удаление истории
     */
    public function delete(Request $request, RatingService $ratings): JsonResponse
    {
        if (! $request->ajax()) {
            return response()->json([
                'success' => false,
                'message' => __('validator.not_ajax'),
            ], 400);
        }

        if (! isAdmin(User::ADMIN)) {
            return response()->json([
                'success' => false,
                'message' => __('main.page_only_admins'),
            ], 403);
        }

        $id = $request->integer('id');

        if (! $id) {
            return response()->json([
                'success' => false,
                'message' => __('validator.deletion'),
            ], 422);
        }

        $ratings->delete($id);

        return response()->json([
            'success' => true,
            'message' => __('main.record_deleted_success'),
        ]);
    }

    /**
     * Пользователь, за которого голосуют, если голос сейчас возможен
     */
    private function recipient(User $me, string $login): User
    {
        $user = User::findByLoginOrFail($login);

        if ($me->id === $user->id) {
            abort(403, __('rating::ratings.reputation_yourself'));
        }

        if ($me->point < setting('editratingpoint')) {
            abort(403, __('rating::ratings.reputation_point', ['point' => plural(setting('editratingpoint'), setting('scorename'))]));
        }

        if ($this->voted($me, $user)) {
            abort(403, __('rating::ratings.reputation_already_changed'));
        }

        return $user;
    }

    /**
     * Голосовать за того же пользователя можно раз в полгода
     */
    private function voted(User $me, User $user): bool
    {
        return Rating::query()
            ->where('user_id', $me->id)
            ->where('recipient_id', $user->id)
            ->where('created_at', '>', now()->subMonths(6))
            ->exists();
    }
}
