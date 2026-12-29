<?php

declare(strict_types=1);

namespace Modules\Reaction\Services;

use App\Models\User;
use App\Services\RatingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Modules\Reaction\Models\Reaction;
use Modules\Reaction\Models\ReactionVote;

/**
 * Реакции на записи
 *
 * Живёт один запрос: копит номера загруженных записей и читает реакции
 * всей страницы разом, когда шаблону понадобится первая
 */
class ReactionService
{
    /**
     * Сколько видов реакций видно под записью до кнопки «Ещё»
     */
    private const int VISIBLE = 8;

    /** @var array<string, array<int, true>> */
    private array $pending = [];

    /** @var array<string, array<int, array<int, array{count: int, mine: bool}>>> */
    private array $loaded = [];

    /**
     * Запоминает записи, реакции которых могут понадобиться
     *
     * @param array<int, int> $ids
     */
    public function collect(string $type, array $ids): void
    {
        foreach ($ids as $id) {
            $this->pending[$type][$id] = true;
        }
    }

    /**
     * Реакции записи: номер реакции => число и отметка текущего пользователя
     *
     * @return array<int, array{count: int, mine: bool}>
     */
    public function for(string $type, int $id): array
    {
        if (! isset($this->loaded[$type][$id])) {
            $this->collect($type, [$id]);
            $this->loadPending();
        }

        return $this->loaded[$type][$id];
    }

    /**
     * Строка реакций под записью: популярные впереди
     */
    public function render(Model $post): string
    {
        $catalog = Reaction::catalog();
        $votes = array_intersect_key($this->for($post->getMorphClass(), (int) $post->getKey()), $catalog);
        uasort($votes, static fn (array $a, array $b): int => $b['count'] <=> $a['count']);

        // Свои видны всегда, даже непопулярные; ради одной лишней кнопка «Ещё» не нужна
        $hidden = array_filter(
            array_slice($votes, self::VISIBLE, null, true),
            static fn (array $vote): bool => ! $vote['mine'],
        );
        $hidden = count($hidden) > 1 ? $hidden : [];
        $visible = array_diff_key($votes, $hidden);

        return view('reaction::_reactions', compact('post', 'catalog', 'visible', 'hidden'))->render();
    }

    /**
     * Выводились ли на странице реакции: без них не нужна и палитра
     */
    public function isUsed(): bool
    {
        return $this->loaded !== [];
    }

    /**
     * Ставит или снимает реакцию
     *
     * Цена приходит из формы: если её успели поменять, списывать другую сумму нельзя
     *
     * @return array{success: false, status: int, message: string}|array{success: true, post: Model, paid: int, share: int}
     */
    public function react(User $user, mixed $type, int $id, int $reactionId, int $price, bool $remove): array
    {
        if (! in_array($type, RatingService::types(), true)) {
            return $this->fail(422, __('reaction::reaction.invalid'));
        }

        /** @var class-string<Model> $class */
        $class = Relation::getMorphedModel($type);
        $post = $class::query()->find($id);

        if (! $post || $post->getAttribute('deleted_at')) {
            return $this->fail(404, __('main.record_not_found'));
        }

        if ((int) $post->getAttribute('user_id') === $user->id) {
            return $this->fail(403, __('reaction::reaction.own'));
        }

        // Действия одного пользователя — по очереди: двойной клик не спишет дважды.
        // Повтор — на случай взаимной блокировки, когда двое платят друг другу
        $result = DB::transaction(function () use ($user, $post, $reactionId, $price, $remove): array {
            User::query()->whereKey($user->id)->lockForUpdate()->first(['id']);

            return $remove
                ? $this->remove($user, $post, $reactionId)
                : $this->put($user, $post, $reactionId, $price);
        }, 3);

        unset($this->loaded[$type][$id]);

        // Монеты уже списаны: сбой уведомления не должен выглядеть отказом
        if ($result['success'] && $result['share'] > 0) {
            rescue(fn () => $this->notifyAuthor($user, $post, $reactionId, $result['share']));
        }

        return $result;
    }

    /**
     * Удаляет реакции записи
     */
    public function deletePostVotes(Model $post): void
    {
        $this->votes($post)->delete();
    }

    /**
     * Удаляет реакции пользователя
     */
    public function deleteUserVotes(User $user): void
    {
        ReactionVote::query()->where('user_id', $user->id)->delete();
    }

    /**
     * Сообщает автору записи о платной реакции и его доле
     */
    private function notifyAuthor(User $user, Model $post, int $reactionId, int $share): void
    {
        $author = User::query()->whereKey($post->getAttribute('user_id'))->first();

        if (! $author) {
            return;
        }

        $link = method_exists($post, 'getViewUrl')
            ? ['url' => $post->getViewUrl(false), 'title' => __('reaction::reaction.notice_link')]
            : ['page' => ''];

        $author->sendMessage(null, textNotice('reaction_paid', [
            'login' => $user->login,
            'emoji' => e(Reaction::catalog()[$reactionId]['emoji'] ?? ''),
            'money' => plural($share, setting('moneyname')),
            ...$link,
        ]));
    }

    /**
     * @return array{success: true, post: Model, paid: int, share: int}
     */
    private function remove(User $user, Model $post, int $reactionId): array
    {
        $this->votes($post)
            ->where('user_id', $user->id)
            ->where('reaction_id', $reactionId)
            ->delete();

        return ['success' => true, 'post' => $post, 'paid' => 0, 'share' => 0];
    }

    /**
     * @return array{success: false, status: int, message: string}|array{success: true, post: Model, paid: int, share: int}
     */
    private function put(User $user, Model $post, int $reactionId, int $price): array
    {
        $reaction = Reaction::query()->where('active', true)->find($reactionId);

        if (! $reaction) {
            return $this->fail(422, __('reaction::reaction.invalid'));
        }

        $own = $this->votes($post)->where('user_id', $user->id);

        if ((clone $own)->where('reaction_id', $reactionId)->exists()) {
            return $reaction->price
                ? $this->fail(422, __('reaction::reaction.already'))
                : ['success' => true, 'post' => $post, 'paid' => 0, 'share' => 0];
        }

        if ($reaction->price !== $price) {
            return $this->fail(422, __('reaction::reaction.price_changed'));
        }

        if (! $user->chargeMoney($reaction->price)) {
            return $this->fail(422, __('reaction::reaction.not_enough'));
        }

        // Бесплатная реакция на запись одна, платные ставятся поверх неё
        if (! $reaction->price) {
            (clone $own)->where('price', 0)->delete();
        }

        ReactionVote::query()->create([
            'relate_type' => $post->getMorphClass(),
            'relate_id'   => $post->getKey(),
            'reaction_id' => $reaction->id,
            'user_id'     => $user->id,
            'price'       => $reaction->price,
        ]);

        $share = intdiv($reaction->price * (int) setting('reaction_author_percent'), 100);

        if ($share > 0) {
            User::query()->whereKey($post->getAttribute('user_id'))->increment('money', $share);
        }

        return ['success' => true, 'post' => $post, 'paid' => $reaction->price, 'share' => $share];
    }

    /**
     * Читает реакции всех накопленных записей одним запросом
     */
    private function loadPending(): void
    {
        $query = ReactionVote::query()
            ->toBase()
            ->select(['relate_type', 'relate_id', 'reaction_id'])
            ->selectRaw('COUNT(*) AS cnt, MAX(user_id = ?) AS mine', [(int) auth()->id()])
            ->groupBy('relate_type', 'relate_id', 'reaction_id');

        $query->where(function ($where): void {
            foreach ($this->pending as $type => $ids) {
                $where->orWhere(static fn ($inner) => $inner
                    ->where('relate_type', $type)
                    ->whereIn('relate_id', array_keys($ids)));
            }
        });

        // Записи без реакций тоже отмечаются прочитанными
        foreach ($this->pending as $type => $ids) {
            foreach ($ids as $id => $true) {
                $this->loaded[$type][$id] = [];
            }
        }

        $this->pending = [];

        foreach ($query->get() as $row) {
            $this->loaded[$row->relate_type][(int) $row->relate_id][(int) $row->reaction_id] = [
                'count' => (int) $row->cnt,
                'mine'  => (bool) $row->mine,
            ];
        }
    }

    /**
     * @return Builder<ReactionVote>
     */
    private function votes(Model $post): Builder
    {
        return ReactionVote::query()
            ->where('relate_type', $post->getMorphClass())
            ->where('relate_id', $post->getKey());
    }

    /**
     * @return array{success: false, status: int, message: string}
     */
    private function fail(int $status, string $message): array
    {
        return ['success' => false, 'status' => $status, 'message' => $message];
    }
}
