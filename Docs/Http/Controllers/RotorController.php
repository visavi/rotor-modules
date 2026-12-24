<?php

declare(strict_types=1);

namespace Modules\Docs\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\ModuleRegistry;
use App\Services\GithubService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RotorController extends Controller
{
    /**
     * Конструктор
     */
    public function __construct(
        private readonly GithubService $githubService
    ) {
        //
    }

    /**
     * Главная страница
     */
    public function index(): View
    {
        $release = $this->githubService->getLatestRelease();

        return view('docs::rotor', compact('release'));
    }

    /**
     * Главная страница
     */
    public function releases(): View
    {
        $releases = paginate($this->githubService->getLatestReleases(), 10);

        return view('docs::releases', compact('releases'));
    }

    /**
     * Страница одного релиза
     *
     * Постоянная ссылка на версию: в списке релиз со временем уезжает
     * на дальние страницы, а этот адрес не меняется
     */
    public function release(string $tag): View
    {
        $releases = $this->githubService->getLatestReleases();

        $index = array_search($tag, array_column($releases, 'tag_name'), true);

        if ($index === false) {
            abort(404, __('docs::rotor.release_not_found'));
        }

        $release = $releases[$index];
        $latest = $index === 0;

        return view('docs::release', compact('release', 'latest'));
    }

    /**
     * Главная страница
     */
    public function commits(Request $request): View
    {
        $commits = $this->githubService->getLatestCommits();
        $commits = paginate($commits, 10);

        return view('docs::commits', compact('commits'));
    }

    /**
     * Публичный каталог модулей
     */
    public function modules(Request $request): View
    {
        $modules = $this->collectModules($this->isRefresh($request));

        return view('docs::modules', compact('modules'));
    }

    /**
     * Страница одного модуля
     *
     * Постоянная ссылка: каталог фильтруется на клиенте, а этим адресом
     * модуль можно дать ссылкой — со своим заголовком и без поиска по списку
     */
    public function module(Request $request, string $module): View
    {
        $modules = $this->collectModules($this->isRefresh($request));

        if (! isset($modules[$module])) {
            abort(404, __('docs::rotor.module_not_found'));
        }

        $info = $modules[$module];
        $name = $module;

        return view('docs::module', compact('info', 'name'));
    }

    /**
     * Опросить реестры заново: запрос держит процесс до ответа всех реестров, поэтому только администрации
     */
    private function isRefresh(Request $request): bool
    {
        return $request->boolean('refresh') && isAdmin();
    }

    /**
     * Убирает из данных реестра ссылки не на http(s): javascript: сработал бы по клику посетителя
     */
    private function withSafeLinks(array $module): array
    {
        $isSafe = static fn (mixed $url): bool => is_string($url) && preg_match('~^https?://~i', $url) === 1;

        foreach (['homepage', 'download_url'] as $field) {
            if (isset($module[$field]) && ! $isSafe($module[$field])) {
                unset($module[$field]);
            }
        }

        if (isset($module['screenshots'])) {
            $module['screenshots'] = array_filter((array) $module['screenshots'], $isSafe);
        }

        return $module;
    }

    /**
     * Агрегирует модули из активных реестров
     *
     * В отличие от админского marketplace не фильтрует по версии сайта
     * (это магазин — версия клиента неизвестна) и отдаёт все версии модуля
     * для выбора под свой Rotor.
     */
    private function collectModules(bool $force): array
    {
        $modules = [];

        $registries = ModuleRegistry::query()->where('active', true)->get();

        foreach ($registries as $registry) {
            $data = $registry->fetch($force);
            $registryLabel = $registry->name ?: $registry->url;

            foreach ($data['modules'] ?? [] as $module) {
                if (! isset($module['module'])) {
                    continue;
                }

                $name = $module['module'];

                if (isset($modules[$name])) {
                    $modules[$name]['conflict'][] = $registryLabel;
                    continue;
                }

                $module = $this->withSafeLinks($module);
                $versions = array_map($this->withSafeLinks(...), $module['versions'] ?? []);

                $modules[$name] = array_merge(
                    array_diff_key($module, ['versions' => true]),
                    $versions[0] ?? [],
                    [
                        'versions' => $versions,
                        'registry' => $registryLabel,
                        'conflict' => [],
                    ],
                );
            }
        }

        ksort($modules);

        return $modules;
    }
}
