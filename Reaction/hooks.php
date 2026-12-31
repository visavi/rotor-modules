<?php

use App\Models\Comment;
use App\Models\User;
use App\Services\DashboardService;
use App\Services\RatingService;
use App\Support\Hook;
use App\Support\Registry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Modules\Reaction\Models\ReactionVote;
use Modules\Reaction\Services\ReactionService;

app()->scoped(ReactionService::class);

// Типы записей объявляют другие модули, поэтому подписка — когда загружены все
app()->booted(static function (): void {
    // Консольным командам и очереди реакции не нужны, а записей они перебирают много
    $collect = ! app()->runningInConsole() || app()->runningUnitTests();

    foreach (RatingService::types() as $type) {
        $class = Relation::getMorphedModel($type);

        // Номера загруженных записей: по ним реакции всей страницы читаются одним запросом
        if ($collect) {
            Event::listen('eloquent.retrieved: ' . $class, static function (Model $post) use ($type): void {
                if ($id = (int) $post->getKey()) {
                    app(ReactionService::class)->collect($type, [$id]);
                }
            });
        }

        Event::listen('eloquent.deleted: ' . $class, static function (Model $post): void {
            app(ReactionService::class)->deletePostVotes($post);
        });
    }

    // Комментарий с ответами не удаляется, а очищается
    Event::listen('eloquent.updated: ' . Comment::class, static function (Comment $comment): void {
        if ($comment->deleted_at && $comment->wasChanged('deleted_at')) {
            app(ReactionService::class)->deletePostVotes($comment);
        }
    });
});

// Записи ленты лежат в кеше, и событие загрузки на них не срабатывает
Registry::onPostsRender(static function (array $posts): void {
    foreach ($posts as $type => $ids) {
        app(ReactionService::class)->collect($type, $ids);
    }
});

Registry::onDeleteUser(static function (User $user): void {
    app(ReactionService::class)->deleteUserVotes($user);
});

// Реакции под записью
Hook::add('postEnd', static function (?Model $post) {
    if (! $post?->getKey() || ! in_array($post->getMorphClass(), RatingService::types(), true)) {
        return null;
    }

    return app(ReactionService::class)->render($post);
});

// Палитра одна на страницу и только там, где есть реакции
Hook::add('footer', static fn () => auth()->check() && app(ReactionService::class)->isUsed()
    ? view('reaction::_palette')->render()
    : null);

// Ссылка в навигации настроек админки
Hook::add('adminSettingsNav', static fn () => '<a class="nav-link" href="' . route('reaction.settings') . '">' . __('reaction::reaction.settings') . '</a>');

// Плитка в админке: набор и цены меняет только босс
Hook::add('adminBlockBoss', static fn () => '<div class="col">
    <a href="' . route('reaction.admin.index') . '" class="app-tile">
        <div class="app-tile-icon" style="background:#fd7e14"><i class="fas fa-face-smile"></i></div>
        <div class="app-tile-label">' . __('reaction::reaction.title') . '</div>
    </a>
</div>');

// Виджет на главной админки. Уровень — как у страницы, на которую он ведёт
Registry::widget('reactions', static fn (int $days): array => [
    'label' => __('reaction::reaction.title'),
    'icon'  => 'fas fa-face-smile',
    'color' => '#fd7e14',
    'type'  => 'bar',
    'url'   => route('reaction.admin.index'),
    'level' => User::BOSS,
    ...DashboardService::trend(ReactionVote::query(), $days),
]);
