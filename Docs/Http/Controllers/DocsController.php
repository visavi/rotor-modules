<?php

declare(strict_types=1);

namespace Modules\Docs\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Modules\Docs\Services\DocsService;

class DocsController extends Controller
{
    public function __construct(private readonly DocsService $docs)
    {
    }

    public function show(string $page = 'rotor-installation'): View
    {
        $rotorPath = base_path("modules/Docs/resources/docs/{$page}.md");
        $laravelPath = base_path("modules/Docs/resources/laravel-docs/{$page}.md");

        if (file_exists($rotorPath)) {
            $raw = (string) file_get_contents($rotorPath);
            $content = $this->docs->render($raw);
            $title = $this->docs->extractTitle($raw) ?? $page;
            $section = 'rotor';
            $menu = $this->docs->buildMenu($page, null);

            $guide = $page === 'rotor-ai' ? $this->docs->aiGuide() : null;

            return view('docs::show', compact('content', 'title', 'menu', 'page', 'section', 'guide'));
        }

        if (file_exists($laravelPath)) {
            $synced = true;
            $raw = (string) file_get_contents($laravelPath);
            $content = $this->docs->render(
                Str::of($raw)
                    ->replace('{{version}}', DocsService::LARAVEL_VERSION)
                    ->after('---')
                    ->after('---')
                    ->toString()
            );
            $title = $this->docs->extractTitle($raw) ?? $page;
            $section = 'laravel';
            $menu = $this->docs->buildMenu(null, $page);

            return view('docs::show', compact('content', 'title', 'menu', 'page', 'section', 'synced'));
        }

        if (! file_exists(base_path('modules/Docs/resources/laravel-docs/installation.md'))) {
            $synced = false;
            $content = null;
            $title = __('docs::rotor.docs_not_loaded');
            $section = 'laravel';
            $menu = $this->docs->buildMenu(null, null);

            return view('docs::show', compact('content', 'title', 'menu', 'page', 'section', 'synced'));
        }

        abort(404);
    }

    /**
     * Инструкция по модулям для ИИ-помощников простым текстом
     */
    public function llms(): Response
    {
        $guide = $this->docs->aiGuide();
        abort_if($guide === null, 404);

        return response($guide, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    public function search(Request $request): View
    {
        $query = $request->input('query');
        $query = is_string($query) ? trim($query) : '';
        $results = mb_strlen($query) >= 3 ? $this->docs->search($query) : [];
        $menu = $this->docs->buildMenu(null, null);

        return view('docs::search', compact('query', 'results', 'menu'));
    }
}
