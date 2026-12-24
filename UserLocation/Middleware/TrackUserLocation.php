<?php

declare(strict_types=1);

namespace Modules\UserLocation\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Modules\UserLocation\Models\UserLocation;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class TrackUserLocation
{
    /**
     * Личные разделы: их адреса и заголовки называют собеседника, поисковый запрос или содержат токен
     */
    private const array PRIVATE_PAGES = ['messages*', 'accounts*', 'settings*', 'profile*', 'payments*', 'notebooks*', 'search*', 'verify*', 'confirm*', 'restore*', 'ratings*', 'users/*/rating'];

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): SymfonyResponse
    {
        $response = $next($request);

        if (
            $response instanceof Response
            && $response->isSuccessful()
            && ! $request->is('admin*')
        ) {
            if (auth()->check()) {
                $content = (string) $response->getContent();

                $pageTitle = __('main.undefined');
                if (preg_match('/<title>(.*?)<\/title>/i', $content, $matches)) {
                    $pageTitle = trim(Str::beforeLast($matches[1], '-'));
                }

                // Из параметров — только номер страницы: в остальных бывают поиск, токены и поля форм
                $page = $request->query('page');
                $uri = $request->getPathInfo() . (is_string($page) && ctype_digit($page) ? '?page=' . $page : '');

                $location = UserLocation::query()->firstOrNew(['user_id' => auth()->id()]);

                // hidden_page ставит контроллер: черновик, запись на модерации.
                // Визит отмечается и там: по нему админ видит последний IP
                if ($request->is(self::PRIVATE_PAGES) || $request->attributes->get('hidden_page')) {
                    $uri = $location->path ?? '/';
                    $pageTitle = $location->title ?? '—';
                }

                $location->fill([
                    'path'       => Str::substr($uri, 0, 191),
                    'title'      => Str::substr($pageTitle, 0, 191),
                    'ip'         => getIp(),
                    'brow'       => getBrowser(),
                    'created_at' => now(),
                ])->save();
            }
        }

        return $response;
    }
}
