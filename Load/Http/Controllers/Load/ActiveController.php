<?php

declare(strict_types=1);

namespace Modules\Load\Http\Controllers\Load;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Load\Models\Down;

class ActiveController extends Controller
{
    /**
     * Мои файлы
     */
    public function files(Request $request): View
    {
        $active = $request->boolean('active', true);
        $user = $this->owner($request);

        if (auth()->check() && auth()->id() !== $user->id) {
            $active = true;
        }

        $downs = Down::query()
            ->active($active)
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->with('category', 'user', 'poll', 'files')
            ->paginate(setting('downlist'))
            ->appends([
                'user'   => $user->login,
                'active' => $active,
            ]);

        $activeCount = Down::query()
            ->active(true)
            ->where('user_id', $user->id)
            ->count();

        $pendingCount = Down::query()
            ->active(false)
            ->where('user_id', $user->id)
            ->count();

        return view('load::downs/active_files', compact('downs', 'user', 'active', 'activeCount', 'pendingCount'));
    }

    /**
     * Мои комментарии
     */
    public function comments(Request $request): View
    {
        $user = $this->owner($request);

        $comments = Comment::query()
            ->select('comments.*', 'title', 'count_comments')
            ->where('comments.relate_type', Down::$morphName)
            ->where('comments.user_id', $user->id)
            ->join('downs', 'comments.relate_id', 'downs.id')
            ->where('downs.active', true)
            ->orderByDesc('comments.created_at')
            ->orderByDesc('comments.id')
            ->with('user', 'poll')
            ->paginate(setting('comments_per_page'))
            ->appends(['user' => $user->login]);

        return view('load::downs/active_comments', compact('comments', 'user'));
    }

    /**
     * Владелец страницы: из ?user= или сам вошедший; массив в адресе — свои страницы
     */
    private function owner(Request $request): User
    {
        $login = $request->input('user');

        return User::findByLoginOrFail(is_string($login) ? $login : auth()->user()?->login);
    }
}
