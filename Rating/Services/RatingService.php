<?php

declare(strict_types=1);

namespace Modules\Rating\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Rating\Models\Rating;

class RatingService
{
    /**
     * Удаляет голос и возвращает получателю репутацию
     */
    public function delete(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $rating = Rating::query()->find($id);

            if (! $rating) {
                return;
            }

            $recipient = $this->lockRecipient($rating->recipient_id);

            $this->revoke($recipient, $rating->vote, Rating::query()->whereKey($id));
        });
    }

    /**
     * Удаляет голоса пользователя вместе с аккаунтом: отданные не должны остаться в чужой репутации
     */
    public function deleteUserVotes(User $user): void
    {
        DB::transaction(function () use ($user): void {
            // По порядку id: одновременные удаления берут блокировки одинаково и не ждут друг друга по кругу
            $recipientIds = Rating::query()
                ->where('user_id', $user->id)
                ->distinct()
                ->orderBy('recipient_id')
                ->pluck('recipient_id');

            foreach ($recipientIds as $recipientId) {
                $recipient = $this->lockRecipient((int) $recipientId);

                foreach (['+', '-'] as $vote) {
                    $this->revoke($recipient, $vote, Rating::query()
                        ->where('user_id', $user->id)
                        ->where('recipient_id', $recipientId)
                        ->where('vote', $vote));
                }
            }

            Rating::query()->where('recipient_id', $user->id)->delete();
        });
    }

    private function lockRecipient(int $id): ?User
    {
        return User::query()->lockForUpdate()->find($id);
    }

    /**
     * Удаляет голоса одного знака и вычитает их из репутации
     *
     * Считаются строки, которые удалил сам запрос: повторное чтение в транзакции видит прежний снимок,
     * и два удаления сразу вычли бы голос дважды. Ниже нуля счётчик не уходит — его могли поправить в админке
     *
     * @param Builder<Rating> $votes
     */
    private function revoke(?User $recipient, string $vote, Builder $votes): void
    {
        $count = (int) $votes->delete();

        if (! $recipient || ! $count) {
            return;
        }

        $field = $vote === '+' ? 'posrating' : 'negrating';

        $recipient->setAttribute($field, max(0, $recipient->getAttribute($field) - $count));
        $recipient->setAttribute('rating', $recipient->posrating - $recipient->negrating);
        $recipient->save();
    }
}
