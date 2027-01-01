<?php

use App\Models\Comment;
use App\Services\DashboardService;
use App\Support\Hook;
use App\Support\Registry;
use Illuminate\Support\Facades\Cache;
use Modules\Load\Models\Down;
use Modules\Load\Services\DownPurchaseService;

// Один экземпляр на запрос: купленное пользователем читается один раз на всю страницу
app()->scoped(DownPurchaseService::class);

// Виджет новых файлов на главной админки
Registry::widget('downs', static fn (int $days): array => [
    'label' => __('load::loads.downs'),
    'icon'  => 'fas fa-download',
    'color' => '#6f42c1',
    'type'  => 'bar',
    'url'   => route('downs.new-files'),
    ...DashboardService::trend(Down::query()->active(), $days),
]);

Registry::sitemap('downs', static function () {
    return Cache::remember('DownsSitemap', 600, static function () {
        $downs = Down::query()
            ->active()
            ->orderByDesc('created_at')
            ->limit(10000)
            ->get();

        $locs = [];
        foreach ($downs as $down) {
            $locs[] = [
                'loc'     => route('downs.view', ['id' => $down->id]),
                'lastmod' => $down->created_at->format('c'),
            ];
        }

        return $locs;
    });
});

// Ссылки на файлы пользователя в анкете
Hook::add('userProfileLinks', static function ($user) {
    // Счётчики живут 5 минут: анкету открывают часто, а два COUNT на каждый показ ни к чему
    [$downs, $comments] = Cache::remember('load_profile_links_' . $user->id, 300, static fn () => [
        Down::query()->where('user_id', $user->id)->count(),
        Comment::query()
            ->where('relate_type', Down::$morphName)
            ->where('user_id', $user->id)
            ->count(),
    ]);

    return view('components.profile.link', [
        // Страницы пользователя закрыты для гостей — гостю карточка без ссылок
        'guests' => false,
        'icon'   => 'fas fa-download',
        'label'  => __('load::loads.loads'),
        'url'    => route('downs.active-files', ['user' => $user->login]),
        'count'  => $downs,
        'extra'  => [
            'label' => __('main.comments'),
            'url'   => route('downs.active-comments', ['user' => $user->login]),
            'count' => $comments,
        ],
    ])->render();
});

// Ссылка в боковом меню
Hook::add('sidebarMenu', static function () {
    return '<li class="treeview' . (request()->is('loads*', 'downs*') ? ' is-expanded' : '') . '">
        <a class="menu-item" href="' . route('loads.index') . '" data-bs-toggle="treeview">
            <i class="menu-icon fas fa-download"></i>
            <span class="menu-label">' . __('load::loads.loads') . '</span>
            <i class="treeview-indicator fa fa-angle-down"></i>
        </a>
        <ul class="treeview-menu">
            <li><a class="treeview-item' . (request()->routeIs('loads.index') ? ' active' : '') . '" href="' . route('loads.index') . '"><i class="icon fas fa-circle fa-xs"></i> ' . __('load::loads.loads_list') . '</a></li>
            <li><a class="treeview-item' . (request()->routeIs('downs.new-files') ? ' active' : '') . '" href="' . route('downs.new-files') . '"><i class="icon fas fa-circle fa-xs"></i> ' . __('load::loads.new_downs') . '</a></li>
            <li><a class="treeview-item' . (request()->routeIs('downs.new-comments') ? ' active' : '') . '" href="' . route('downs.new-comments') . '"><i class="icon fas fa-circle fa-xs"></i> ' . __('load::loads.new_comments') . '</a></li>
        </ul>
    </li>';
}, 15);

// Ссылка в блоке редактора в админке
Hook::add('adminBlockEditor', static function () {
    return '<div class="col">
        <a href="' . route('admin.loads.index') . '" class="app-tile">
            <div class="app-tile-icon" style="background:#6c757d"><i class="fas fa-download"></i></div>
            <div class="app-tile-label">' . __('load::loads.loads') . '<span class="badge bg-adaptive app-tile-badge">' . statsLoad() . '</span></div>
        </a>
    </div>';
});

// Ссылка в навигации настроек админки
Hook::add('adminSettingsNav', static fn () => '<a class="nav-link" href="' . route('load.settings') . '">' . __('load::loads.settings') . '</a>');

// Строки FAQ: что открывает актив и за что начисляют
Registry::faqReward('load::loads.faq_reward', 'down_point', 'down_money');
