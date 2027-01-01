<?php

namespace Modules\Docs\Tests\Feature;

use Illuminate\Support\Facades\Http;
use Modules\Docs\Services\DocsService;
use Tests\ModuleTestCase;

class DocsTest extends ModuleTestCase
{
    protected string $moduleName = 'Docs';

    private DocsService $docs;

    protected function setUp(): void
    {
        parent::setUp();

        // Версия в меню тянется с GitHub — в тестах за ней в сеть не ходим.
        // Заглушка адресная: wildcard перехватывал бы и запросы реестров модулей
        Http::fake(['api.github.com/*' => Http::response([['tag_name' => 'v14.3.0']])]);

        $this->docs = new DocsService();
    }

    public function testModulesCatalogShowsReleaseDate(): void
    {
        \App\Models\ModuleRegistry::query()->delete();

        Http::fake([
            '*' => Http::response([
                'name'    => 'Test Registry',
                'modules' => [
                    [
                        'module'   => 'Dated',
                        'name'     => 'Модуль с датой',
                        'versions' => [
                            ['version' => '1.1.0', 'requires' => '', 'released_at' => '2020-01-02'],
                            ['version' => '1.0.0', 'requires' => '', 'released_at' => '2019-03-04'],
                        ],
                    ],
                    [
                        'module'   => 'Undated',
                        'name'     => 'Модуль без даты',
                        'versions' => [
                            ['version' => '1.0.0', 'requires' => ''],
                        ],
                    ],
                ],
            ]),
        ]);

        \App\Models\ModuleRegistry::factory()->create(['url' => 'https://registry.example.com/modules.json', 'active' => true]);

        $response = $this->get('/rotor/modules');

        $response->assertOk();
        $response->assertSee('data-released="2020-01-02"', false);
        $response->assertSee('02.01.2020');
        // Дата есть и в списке прошлых версий
        $response->assertSee('04.03.2019');
        // Версия без released_at остаётся без даты — в сортировке уходит в конец
        $response->assertSee('data-released=""', false);
        $response->assertSee('<option value="released">', false);
        // Из каталога ведёт постоянная ссылка на страницу модуля
        $response->assertSee('href="/rotor/modules/Dated"', false);
    }

    public function testModulesCatalogSeparatesLanguages(): void
    {
        \App\Models\ModuleRegistry::query()->delete();

        Http::fake([
            '*' => Http::response([
                'name'    => 'Test Registry',
                'modules' => [
                    ['module' => 'LangKlingon', 'name' => 'Клингонский', 'versions' => [['version' => '1.0.0']]],
                    ['module' => 'Language', 'name' => 'Не язык', 'versions' => [['version' => '1.0.0']]],
                ],
            ]),
        ]);

        \App\Models\ModuleRegistry::factory()->create(['url' => 'https://registry.example.com/modules.json', 'active' => true]);

        $html = (string) $this->get('/rotor/modules')->assertOk()->getContent();

        preg_match_all('/data-group="(\w+)".*?data-name="([^"]*)"/s', $html, $matches);

        $this->assertEquals(['клингонский' => 'languages', 'не язык' => 'modules'], array_combine($matches[2], $matches[1]));
    }

    public function testModulePageIsRendered(): void
    {
        \App\Models\ModuleRegistry::query()->delete();

        Http::fake([
            '*' => Http::response([
                'name'    => 'Test Registry',
                'modules' => [
                    [
                        'module'      => 'Dated',
                        'name'        => 'Модуль с датой',
                        'description' => 'Описание модуля',
                        'screenshots' => ['https://example.com/shot.png'],
                        'versions'    => [
                            ['version' => '1.1.0', 'requires' => '', 'released_at' => '2020-01-02', 'changelog' => 'Что нового'],
                            ['version' => '1.0.0', 'requires' => '', 'released_at' => '2019-03-04'],
                        ],
                    ],
                ],
            ]),
        ]);

        \App\Models\ModuleRegistry::factory()->create(['url' => 'https://registry.example.com/modules.json', 'active' => true]);

        $this->get('/rotor/modules/Dated')
            ->assertOk()
            ->assertSee('Модуль с датой')
            ->assertSee('Описание модуля')
            ->assertSee('Что нового')
            ->assertSee('https://example.com/shot.png')
            // Прошлые версии на своей странице раскрыты
            ->assertSee('04.03.2019');

        // В общем каталоге скриншоты не выводятся — список остаётся компактным
        $this->get('/rotor/modules')->assertOk()->assertDontSee('https://example.com/shot.png');

        $this->get('/rotor/modules/Missing')->assertNotFound();
    }

    public function testPageIsRendered(): void
    {
        $this->get('/docs/rotor-modules')
            ->assertOk()
            ->assertSee('Модули')
            ->assertSee('module.php');
    }

    public function testPageWithArrayQueryIsRendered(): void
    {
        // Массив вместо строки в адресе раньше ронял меню поиска с 500
        $this->get('/docs/rotor-modules?query[]=module')->assertOk();
    }

    public function testDefaultPageIsInstallation(): void
    {
        $this->get('/docs')->assertOk()->assertSee('Установка');
    }

    public function testAnchorsSurviveMarkdown(): void
    {
        $html = $this->docs->render("<a name=\"web-servers\"></a>\n## Web-серверы\n\n<script>alert(1)</script>");

        // Якорь Laravel переезжает на сам заголовок
        $this->assertStringContainsString('<h2 id="web-servers">Web-серверы', $html);
        $this->assertStringContainsString('href="#web-servers"', $html);
        $this->assertStringNotContainsString('<a id="web-servers"></a>', $html);
        $this->assertStringNotContainsString('<script>', $html);
    }

    public function testHeadingsGetAnchors(): void
    {
        $html = $this->docs->render("# Версионирование\n\n## Что считается публичным API\n\n### 14.x\n\n## Что считается публичным API");

        $this->assertStringContainsString('<h2 id="chto-schitaetsya-publichnym-api">', $html);
        $this->assertStringContainsString('href="#chto-schitaetsya-publichnym-api"', $html);
        // Повтор заголовка не дублирует id, id с цифры не начинается
        $this->assertStringContainsString('<h2 id="chto-schitaetsya-publichnym-api-2">', $html);
        $this->assertStringContainsString('<h3 id="section-14x">', $html);
        // h1 скрыт на странице — без якоря
        $this->assertStringContainsString('<h1>Версионирование</h1>', $html);
    }

    public function testUnknownPageIsNotFound(): void
    {
        // Проверяем только когда документация Laravel загружена: без неё раздел
        // отвечает страницей-заглушкой, а не 404
        if (! file_exists(base_path('modules/Docs/resources/laravel-docs/installation.md'))) {
            $this->markTestSkipped('Документация Laravel не синхронизирована');
        }

        $this->get('/docs/no-such-page')->assertNotFound();
    }

    public function testEveryMenuItemHasItsPage(): void
    {
        $missing = [];

        foreach ($this->docs->getRotorMenu() as $group) {
            foreach ($group['items'] as $item) {
                if (! file_exists(base_path('modules/Docs/resources/docs/' . $item['page'] . '.md'))) {
                    $missing[] = $item['page'];
                }
            }
        }

        $this->assertSame([], $missing, 'В навигации есть ссылки на несуществующие страницы');
    }

    public function testTitleIsTakenFromHeading(): void
    {
        $this->assertSame('Модули', $this->docs->extractTitle("# Модули\n\nтекст"));
        $this->assertNull($this->docs->extractTitle('текст без заголовка'));
    }

    public function testSearchFindsPage(): void
    {
        $results = $this->docs->search('module.php');

        $this->assertNotEmpty($results);
        $this->assertContains('/docs/rotor-modules', array_column($results, 'href'));
    }

    public function testShortQueryIsIgnored(): void
    {
        $this->get('/docs/find?query=мо')
            ->assertOk()
            ->assertSee('Минимум 3 символа');
    }

    public function testArrayQueryIsIgnored(): void
    {
        // Массив вместо строки в адресе раньше ронял страницу с 500
        $this->get('/docs/find?query[]=module')->assertOk();
    }

    public function testSearchPageShowsResults(): void
    {
        $this->get('/docs/find?query=module.php')
            ->assertOk()
            ->assertSee('Найдено:');
    }

    public function testRotorPagesAreOpen(): void
    {
        $this->get('/rotor')->assertOk();
    }

    public function testRotorPageHasTitle(): void
    {
        $this->get('/rotor')
            ->assertOk()
            ->assertSee('<title>RotorCMS - ', false);
    }

    public function testRegistryLinksAreFiltered(): void
    {
        \App\Models\ModuleRegistry::query()->delete();
        \App\Models\ModuleRegistry::factory()->create([
            'url'         => 'https://registry.example.com/modules.json',
            'active'      => true,
            'cached_at'   => now(),
            'cached_data' => ['modules' => [[
                'module'      => 'Evil',
                'homepage'    => 'javascript:alert(1)',
                'screenshots' => ['javascript:alert(2)', 'https://example.com/shot.png'],
                'versions'    => [
                    ['version' => '1.1.0', 'download_url' => 'javascript:alert(3)'],
                    ['version' => '1.0.0', 'download_url' => 'https://example.com/evil.zip'],
                ],
            ]]],
        ]);

        $this->get('/rotor/modules/Evil')
            ->assertOk()
            ->assertDontSee('javascript:alert', false)
            ->assertSee('https://example.com/shot.png', false)
            ->assertSee('https://example.com/evil.zip', false);
    }

    public function testOnlyAdminRefreshesRegistries(): void
    {
        Http::fake(['registry.example.com/*' => Http::response(['modules' => []])]);

        \App\Models\ModuleRegistry::query()->delete();
        \App\Models\ModuleRegistry::factory()->create([
            'url'         => 'https://registry.example.com/modules.json',
            'active'      => true,
            'cached_at'   => now(),
            'cached_data' => ['modules' => []],
        ]);
        $asked = static fn ($request) => str_contains($request->url(), 'registry.example.com');

        $this->get('/rotor/modules?refresh=1')->assertOk();
        Http::assertNotSent($asked);

        $this->actingAs(\App\Models\User::factory()->boss()->create())->get('/rotor/modules?refresh=1')->assertOk();
        Http::assertSent($asked);
    }

    public function testMarkdownDropsUnsafeLinks(): void
    {
        $html = $this->docs->render('[a](javascript:alert(1)) [b](/docs/cache) [c](https://example.com)');

        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringContainsString('href="/docs/cache"', $html);
        $this->assertStringContainsString('href="https://example.com"', $html);
    }

    public function testAiGuideIsServedAsText(): void
    {
        $guide = (string) $this->docs->aiGuide();
        $this->assertNotSame('', $guide);

        $response = $this->get('/docs/llms.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=utf-8');
        $this->assertSame($guide, $response->getContent());

        // Кнопка копирует тот же текст и есть только на своей странице
        $this->get('/docs/rotor-ai')->assertOk()->assertSee('data-copy="' . e($guide) . '"', false);
        $this->get('/docs/rotor-modules')->assertOk()->assertDontSee(__('docs::rotor.ai_copy'));
    }
}
