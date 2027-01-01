<?php

declare(strict_types=1);

namespace Modules\Docs\Services;

use Illuminate\Support\Str;

class DocsService
{
    public const string LARAVEL_VERSION = '13.x';

    private const array SKIP_FILES = ['documentation', 'readme', 'license', 'navigation'];

    /** Метка якоря, переживающая рендер markdown */
    private const string ANCHOR_TOKEN = '@@docs-anchor:';

    /**
     * Извлекает заголовок h1 из markdown
     */
    public function extractTitle(string $raw): ?string
    {
        if (preg_match('/^#\s+(.+)$/m', $raw, $m)) {
            return trim($m[1]);
        }

        return null;
    }

    /**
     * Инструкция по модулям для ИИ-помощников
     *
     * Файл лежит в ядре: тот же текст попадает в архив как AGENTS.md. До 14.12 его нет
     */
    public function aiGuide(): ?string
    {
        $path = resource_path('ai/modules.md');

        return is_file($path) ? (string) file_get_contents($path) : null;
    }

    /**
     * Рендерит markdown в html
     *
     * Якоря в документации Laravel заданы тегами `<a name="section"></a>`, а html
     * из markdown вырезается. Подменяем их на токен, который переживёт рендер,
     * и возвращаем уже своей разметкой — без остального html из исходника
     */
    public function render(string $raw): string
    {
        $md = preg_replace('/<a\s+name="([\w-]+)"\s*><\/a>/i', self::ANCHOR_TOKEN . '$1@@', $raw) ?? $raw;

        $html = Str::of($md)->markdown(['html_input' => 'strip', 'allow_unsafe_links' => false])->toString();

        $html = preg_replace(
            '/(?:<p>)?' . preg_quote(self::ANCHOR_TOKEN, '/') . '([\w-]+)@@(?:<\/p>)?/',
            '<a id="$1"></a>',
            $html,
        ) ?? $html;

        return $this->linkHeadings($html);
    }

    /**
     * Даёт заголовкам h2–h4 якорь и ссылку на него — чтобы скопировать адрес раздела
     *
     * Якорь из `<a name>` прямо перед заголовком (документация Laravel) переносится
     * на сам заголовок, остальным id строится из текста
     */
    private function linkHeadings(string $html): string
    {
        $used = [];

        return preg_replace_callback(
            '/(?:<a id="([\w-]+)"><\/a>\s*)?<h([2-4])>(.*?)<\/h\2>/s',
            function (array $m) use (&$used): string {
                $id = $m[1] ?: $this->headingSlug($m[3]);

                if (isset($used[$id])) {
                    $id .= '-' . ++$used[$id];
                } else {
                    $used[$id] = 1;
                }

                return "<h{$m[2]} id=\"{$id}\">{$m[3]}"
                    . " <a class=\"docs-anchor\" href=\"#{$id}\" aria-hidden=\"true\">#</a></h{$m[2]}>";
            },
            $html,
        ) ?? $html;
    }

    /**
     * Строит id заголовка латиницей — ссылка копируется без %-кодов
     *
     * id с цифры не берёт querySelector, которым main.js прокручивает к якорю
     */
    private function headingSlug(string $heading): string
    {
        $slug = Str::slug(html_entity_decode(strip_tags($heading)), '-', 'ru');

        return preg_match('/^[a-z]/', $slug) ? $slug : 'section-' . ($slug ?: 'untitled');
    }

    /**
     * Возвращает объединённое меню навигации
     */
    public function buildMenu(?string $rotorPage, ?string $laravelPage): array
    {
        return [
            'rotor'   => ['nav' => $this->getRotorMenu(), 'page' => $rotorPage],
            'laravel' => ['nav' => $this->getLaravelMenu(), 'page' => $laravelPage],
        ];
    }

    public function getRotorMenu(): array
    {
        $path = base_path('modules/Docs/resources/docs/navigation.md');

        return file_exists($path)
            ? $this->parseMenuMarkdown((string) file_get_contents($path))
            : [];
    }

    public function getLaravelMenu(): array
    {
        $path = base_path('modules/Docs/resources/laravel-docs/documentation.md');

        if (! file_exists($path)) {
            return [];
        }

        $md = Str::of((string) file_get_contents($path))
            ->after('---')
            ->after('---')
            ->replace('{{version}}', self::LARAVEL_VERSION)
            ->replace('/docs/' . self::LARAVEL_VERSION . '/', '/docs/')
            ->toString();

        return $this->parseMenuMarkdown($md);
    }

    /**
     * Поиск по обеим секциям документации
     */
    public function search(string $query): array
    {
        return array_merge(
            $this->searchInDir(base_path('modules/Docs/resources/docs'), $query, 'rotor'),
            $this->searchInDir(base_path('modules/Docs/resources/laravel-docs'), $query, 'laravel'),
        );
    }

    /**
     * Парсит markdown меню Laravel в массив групп
     */
    private function parseMenuMarkdown(string $md): array
    {
        $menu = [];
        $currentGroup = null;

        foreach (explode("\n", $md) as $line) {
            if (preg_match('/^- ## (.+)$/', trim($line), $m)) {
                if ($currentGroup !== null) {
                    $menu[] = $currentGroup;
                }
                $currentGroup = ['title' => trim($m[1]), 'items' => []];
            } elseif ($currentGroup !== null && preg_match('/- \[(.+)]\(([^)]+)\)/', $line, $m)) {
                $href = trim($m[2]);
                $page = basename($href);
                $currentGroup['items'][] = compact('href', 'page') + ['title' => trim($m[1])];
            }
        }

        if ($currentGroup !== null) {
            $menu[] = $currentGroup;
        }

        return $menu;
    }

    /**
     * Поиск по markdown файлам в директории
     */
    private function searchInDir(string $dir, string $query, string $type): array
    {
        $results = [];

        if (! is_dir($dir)) {
            return $results;
        }

        foreach (glob("{$dir}/*.md") ?: [] as $file) {
            $base = basename($file, '.md');

            if (in_array($base, self::SKIP_FILES, true)) {
                continue;
            }

            $raw = preg_replace('/^---.*?---\s*/s', '', (string) file_get_contents($file)) ?? '';

            if (mb_stripos($raw, $query) === false) {
                continue;
            }

            $title = $this->extractTitle($raw) ?? $base;
            $href = "/docs/{$base}";
            $excerpt = $this->buildExcerpt($raw, $query);

            $results[] = compact('title', 'href', 'type', 'excerpt');
        }

        return $results;
    }

    /**
     * Формирует excerpt вокруг найденного слова
     */
    private function buildExcerpt(string $raw, string $query): string
    {
        $text = preg_replace('/```[\w]*\n[\s\S]*?```/u', '', $raw) ?? $raw;

        $pos = mb_stripos($text, $query) ?: 0;
        $start = max(0, $pos - 100);

        if ($start > 0) {
            $firstSpace = mb_strpos($text, ' ', $start);
            $start = $firstSpace !== false ? $firstSpace + 1 : $start;
        }

        $excerpt = mb_substr($text, $start, 500);
        $excerpt = preg_replace('/^#\s+.+$/mu', '', $excerpt) ?? $excerpt;
        $excerpt = preg_replace('/^#{2,6}\s+(.+)$/mu', '**$1**', $excerpt) ?? $excerpt;
        $excerpt = trim(preg_replace('/\n{3,}/', "\n\n", $excerpt) ?? $excerpt);

        if (mb_strlen($excerpt) > 400) {
            // Без пробела в первых 400 символах false обрезал выдержку до пустой строки
            $excerpt = mb_substr($excerpt, 0, mb_strrpos(mb_substr($excerpt, 0, 400), ' ') ?: 400);
        }

        return $excerpt;
    }
}
