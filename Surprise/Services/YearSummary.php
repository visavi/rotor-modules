<?php

declare(strict_types=1);

namespace Modules\Surprise\Services;

use App\Models\Module;
use App\Models\Poll;
use App\Models\User;
use App\Services\RatingService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Итоги года пользователя
 *
 * Считаются только разделы включённых модулей: модели остальных не зарегистрированы.
 * Модули напрямую не упоминаются, поэтому отсутствие любого из них ничего не ломает
 */
class YearSummary
{
    /**
     * Раздел => колонка автора и вес записи при выборе звания: статья труднее комментария
     */
    private const array TYPES = [
        'posts'     => ['user_id', 1],
        'comments'  => ['user_id', 1],
        'topics'    => ['user_id', 0],
        'articles'  => ['user_id', 10],
        'photos'    => ['user_id', 5],
        'downs'     => ['user_id', 10],
        'items'     => ['user_id', 5],
        'offers'    => ['user_id', 5],
        'guestbook' => ['user_id', 1],
        'walls'     => ['author_id', 1],
    ];

    /** Разделы, где среди записей выбирается лучшая */
    private const array BEST = ['posts', 'comments', 'articles', 'photos', 'downs', 'offers'];

    /** С такого числа записей любимые часы и звание не случайны */
    private const int MIN_RECORDS = 10;

    /** Меньше авторов — место среди них ни о чём не говорит */
    private const int MIN_AUTHORS = 10;

    /**
     * Итоги за год, из кэша: в праздники страницу открывают часто
     *
     * @return array{counts: array<string, int>, total: int, days: int, month: int|null, daytime: string|null, daytime_percent: int, likes: int, best: array{title: string, url: string, rating: int}|null, gifts_received: int, gifts_sent: int, place: int|null, rank: string}
     */
    public function get(User $user, int $year): array
    {
        return Cache::remember(
            "surprise_summary_{$year}_{$user->id}",
            3600,
            fn (): array => $this->collect($user, $year),
        );
    }

    /**
     * @return array{counts: array<string, int>, total: int, days: int, month: int|null, daytime: string|null, daytime_percent: int, likes: int, best: array{title: string, url: string, rating: int}|null, gifts_received: int, gifts_sent: int, place: int|null, rank: string}
     */
    private function collect(User $user, int $year): array
    {
        // Время в базе — сайта, а год, день и час нужны по часам пользователя
        $shift = (int) $user->timezone;
        [$from, $to] = $this->period($year, $shift);

        $counts = $days = $months = $daytimes = [];

        foreach (array_keys(self::TYPES) as $type) {
            $dates = $this->records($type, $from, $to)
                ?->where(self::TYPES[$type][0], $user->id)
                ->toBase()
                ->pluck('created_at');

            if (! $dates || $dates->isEmpty()) {
                continue;
            }

            $counts[$type] = $dates->count();

            // Тема создаётся вместе с сообщением, оно уже посчитано
            if ($type === 'topics') {
                continue;
            }

            foreach ($dates as $date) {
                $date = CarbonImmutable::parse($date)->addHours($shift);
                $days[$date->format('md')] = true;
                $months[$date->month] = ($months[$date->month] ?? 0) + 1;
                $daytime = $this->daytime($date->hour);
                $daytimes[$daytime] = ($daytimes[$daytime] ?? 0) + 1;
            }
        }

        $total = array_sum($counts) - ($counts['topics'] ?? 0);
        arsort($months);
        arsort($daytimes);
        $enough = $total >= self::MIN_RECORDS;
        [$received, $sent] = $this->gifts($user, $from, $to);

        return [
            'counts'          => $counts,
            'total'           => $total,
            'days'            => count($days),
            'month'           => $enough ? array_key_first($months) : null,
            'daytime'         => $enough ? array_key_first($daytimes) : null,
            'daytime_percent' => $enough ? (int) round(reset($daytimes) * 100 / $total) : 0,
            'likes'           => $this->likes($user, $from, $to),
            'best'            => $this->best($user, $from, $to),
            'gifts_received'  => $received,
            'gifts_sent'      => $sent,
            'place'           => $this->place($user, $year, $total),
            'rank'            => $this->rank($counts, $total, $sent),
        ];
    }

    /**
     * Начало года и начало следующего по часам пользователя
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function period(int $year, int $shift = 0): array
    {
        $start = CarbonImmutable::parse($year . '-01-01 00:00:00');

        return [$start->subHours($shift), $start->addYear()->subHours($shift)];
    }

    /**
     * Записи раздела за период, null — модуль раздела выключен
     *
     * @return Builder<Model>|null
     */
    private function records(string $type, CarbonImmutable $from, CarbonImmutable $to): ?Builder
    {
        $class = Relation::getMorphedModel($type);

        if (! $class) {
            return null;
        }

        /** @var Model $model */
        $model = new $class();

        return $model->newQuery()
            ->where($model->qualifyColumn('created_at'), '>=', $from)
            ->where($model->qualifyColumn('created_at'), '<', $to)
            // Черновики и записи на проверке. У объявлений active снимается по сроку — они считаются все
            ->when(
                $type !== 'items' && $model->hasNamedScope('active'),
                static fn (Builder $query) => $query->where($model->qualifyColumn('active'), true),
            );
    }

    private function daytime(int $hour): string
    {
        return match (true) {
            $hour >= 5 && $hour < 11  => 'morning',
            $hour >= 11 && $hour < 17 => 'day',
            $hour >= 17 && $hour < 23 => 'evening',
            default                   => 'night',
        };
    }

    /**
     * Плюсы, полученные за год, в том числе за старые записи
     */
    private function likes(User $user, CarbonImmutable $from, CarbonImmutable $to): int
    {
        $likes = 0;

        foreach (RatingService::types() as $type) {
            $class = Relation::getMorphedModel($type);

            if (! $class) {
                continue;
            }

            /** @var Model $model */
            $model = new $class();

            $likes += Poll::query()
                ->where('relate_type', $type)
                ->where('vote', '+')
                ->where('created_at', '>=', $from)
                ->where('created_at', '<', $to)
                ->whereIn('relate_id', $model->newQuery()->where('user_id', $user->id)->select($model->getKeyName()))
                ->count();
        }

        return $likes;
    }

    /**
     * Запись года с самым высоким рейтингом
     *
     * @return array{title: string, url: string, rating: int}|null
     */
    private function best(User $user, CarbonImmutable $from, CarbonImmutable $to): ?array
    {
        $best = null;

        foreach (self::BEST as $type) {
            $record = $this->records($type, $from, $to)
                ?->where('user_id', $user->id)
                ->where('rating', '>', $best['rating'] ?? 0)
                ->orderByDesc('rating')
                ->first();

            $link = $record ? $this->link($type, $record) : null;

            if ($record && $link) {
                $best = $link + ['rating' => (int) $record->getAttribute('rating')];
            }
        }

        return $best;
    }

    /**
     * Заголовок и адрес записи: у сообщения и комментария — страницы, где они оставлены
     *
     * @return array{title: string, url: string}|null
     */
    private function link(string $type, Model $record): ?array
    {
        if ($type === 'posts') {
            $topic = $record->getRelationValue('topic');

            // Связь отдаёт пустую тему, если строки в базе нет
            return $topic instanceof Model && $topic->exists ? [
                'title' => (string) $topic->getAttribute('title'),
                'url'   => route('topics.topic', ['id' => $topic->getKey(), 'pid' => $record->getKey()], false),
            ] : null;
        }

        if ($type === 'comments') {
            // Модуль записи мог быть выключен, а сама запись снята с публикации
            $record = Relation::getMorphedModel((string) $record->getAttribute('relate_type'))
                ? $record->getRelationValue('relate')
                : null;

            if (! $record instanceof Model
                || (array_key_exists('active', $record->getAttributes()) && ! $record->getAttribute('active'))
            ) {
                return null;
            }
        }

        $title = (string) $record->getAttribute('title');

        return $title !== '' && method_exists($record, 'getViewUrl')
            ? ['title' => $title, 'url' => $record->getViewUrl(false)]
            : null;
    }

    /**
     * Полученные и подаренные подарки
     *
     * @return array{0: int, 1: int}
     */
    private function gifts(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        if (! array_key_exists('Gift', Module::getEnabledModules())) {
            return [0, 0];
        }

        $count = static fn (string $column): int => DB::table('gifts_users')
            ->where($column, $user->id)
            ->where('created_at', '>=', $from)
            ->where('created_at', '<', $to)
            ->count();

        return [$count('user_id'), $count('send_user_id')];
    }

    /**
     * Доля авторов, написавших за год меньше. Меньше половины не показываем: это не похвала
     */
    private function place(User $user, int $year, int $total): ?int
    {
        // Подсчёт по всем авторам один на сайт
        $authors = Cache::remember("surprise_authors_{$year}", 21600, function () use ($year): array {
            [$from, $to] = $this->period($year);
            $authors = [];

            foreach (self::TYPES as $type => [$column]) {
                if ($type === 'topics') {
                    continue;
                }

                $rows = $this->records($type, $from, $to)
                    ?->toBase()
                    ->selectRaw($column . ' as author, count(*) as total')
                    ->groupBy($column)
                    ->pluck('total', 'author') ?? [];

                foreach ($rows as $author => $count) {
                    $authors[$author] = ($authors[$author] ?? 0) + (int) $count;
                }
            }

            return $authors;
        });

        // Гости гостевой книги, удалённые пользователи и сам пользователь
        unset($authors[0], $authors[''], $authors[$user->id]);

        if (count($authors) < self::MIN_AUTHORS) {
            return null;
        }

        $less = count(array_filter($authors, static fn (int $count) => $count < $total));
        $percent = intdiv($less * 100, count($authors));

        return $percent >= 50 ? $percent : null;
    }

    /**
     * Звание года — по разделу, в который вложено больше всего труда
     *
     * @param array<string, int> $counts
     */
    private function rank(array $counts, int $total, int $giftsSent): string
    {
        $scores = ['gifts' => $giftsSent * 3];

        foreach ($counts as $type => $count) {
            $scores[$type] = $count * self::TYPES[$type][1];
        }

        arsort($scores);

        return $total + $giftsSent >= self::MIN_RECORDS ? (string) array_key_first($scores) : 'observer';
    }
}
