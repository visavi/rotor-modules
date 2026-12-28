<?php

declare(strict_types=1);

namespace Modules\Forum\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Forum\Models\Post;
use Modules\Forum\Models\Topic;

class NewController extends Controller
{
    /**
     * Вывод тем
     */
    public function topics(Request $request): View
    {
        $sort = $request->input('sort', 'date');
        $order = $request->input('order', 'desc');

        [$sorting, $orderBy] = Topic::getSorting($sort, $order);

        $topics = Topic::query()
            ->orderBy(...$orderBy)
            // Дата перед id — под индекс: без неё сортировка по сообщениям читает всю таблицу
            ->orderBy('topics.updated_at', $orderBy[1])
            ->orderBy('topics.id', $orderBy[1])
            ->with('forum', 'user', 'lastPost.user')
            // Иконке в списке нужен только факт наличия опроса, сам он не грузится
            ->withExists('vote')
            ->capped()
            ->paginate(setting('forumtem'))
            ->appends(compact('sort', 'order'));

        return view('forum::forums/new_topics', compact('topics', 'sorting'));
    }

    /**
     * Вывод сообщений
     */
    public function posts(Request $request): View
    {
        $period = $request->integer('period');

        $sort = $request->input('sort', 'date');
        $order = $request->input('order', 'desc');

        [$sorting, $orderBy] = Post::getSorting($sort, $order);

        $posts = Post::query()
            ->when($period, static function (Builder $query) use ($period) {
                return $query->where('created_at', '>', now()->subDays($period));
            })
            ->orderBy(...$orderBy)
            // Дата перед id — под индекс: без неё сортировка по рейтингу читает всю таблицу
            ->orderBy('posts.created_at', $orderBy[1])
            ->orderBy('posts.id', $orderBy[1])
            ->with('topic', 'user', 'poll')
            ->capped()
            ->paginate(setting('forumpost'))
            ->appends(compact('period', 'sort', 'order'));

        return view('forum::forums/new_posts', compact('posts', 'period', 'sort', 'order', 'sorting'));
    }
}
