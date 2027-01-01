<?php

namespace Modules\Load\Tests\Feature;

use App\Models\File;
use App\Models\User;
use App\Services\AdultService;
use App\Services\FeedService;
use App\Support\Registry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Modules\Load\Models\Down;
use Modules\Load\Models\Load;
use Tests\ModuleTestCase;

class DownAdultTest extends ModuleTestCase
{
    protected string $moduleName = 'Load';

    private User $author;

    private User $buyer;

    private Down $down;

    private File $zip;

    /** @var array<int, string> */
    private array $paths = [];

    protected function setUp(): void
    {
        parent::setUp();

        Relation::morphMap([Down::$morphName => Down::class]);

        // Тип ленты регистрирует ModuleServiceProvider, в тестах модуль поднимается вручную
        Registry::feed(Down::class, (require base_path('modules/Load/module.php'))['models'][Down::class]['feed']);

        $this->overrideSetting('adult_content', AdultService::ALL);
        $this->overrideSetting('down_paid', 1);
        $this->overrideSetting('downupload', 1);
        $this->overrideSetting('floodstime', 0);
        $this->overrideSetting('down_paid_fee', 10);
        $this->overrideSetting('down_price_max', 1000);
        $this->overrideSetting('down_guest_download', 1);
        $this->overrideSetting('down_allow_links', 1);
        $this->overrideSetting('feed_downs_show', 1);
        $this->overrideSetting('down_title_min', 3);
        $this->overrideSetting('down_title_max', 50);
        $this->overrideSetting('down_text_min', 10);
        $this->overrideSetting('down_text_max', 1000);
        $this->overrideSetting('down_moderation', 1);
        $this->overrideSetting('maxfiles', 5);
        $this->overrideSetting('down_link_min', 5);
        $this->overrideSetting('down_link_max', 100);

        $this->author = User::factory()->create(['money' => 0, 'apikey' => Str::random(32)]);
        // Бонус за вход уже получен, иначе он изменит баланс
        $this->buyer = User::factory()->create(['money' => 500, 'apikey' => Str::random(32), 'timebonus' => now()]);

        $this->down = Down::factory()->create([
            'category_id' => Load::factory()->create()->id,
            'user_id'     => $this->author->id,
            'active'      => true,
            'links'       => ['https://example.com/secret.zip'],
            'price'       => 0,
            'title'       => 'Взрослая загрузка',
            'text'        => '<p>Секретное описание загрузки</p>',
            'adult'       => true,
        ]);

        $this->zip = $this->attach('zip', 'application/zip');
        $this->attach('mp3', 'audio/mpeg');
        $this->attach('mp4', 'video/mp4');
        $this->attach('jpg', 'image/jpeg');
    }

    protected function tearDown(): void
    {
        foreach ($this->paths as $path) {
            @unlink(public_path($path));
        }

        parent::tearDown();
    }

    public function testContentIsHiddenEverywhere(): void
    {
        foreach ([null, $this->buyer] as $user) {
            $user && $this->actingAs($user);

            foreach ($this->pages() as $url => $content) {
                $this->assertStringContainsString('Взрослая загрузка', $content, $url);

                foreach (['Секретное', 'paid-test', 'secret.zip', '/download/'] as $secret) {
                    $this->assertStringNotContainsString($secret, $content, $url);
                }
            }
        }

        $this->getJson('/api/downs/' . $this->down->id)->assertJsonPath('data.adult_hidden', true)->assertJsonPath('data.files', [])->assertJsonPath('data.can_download', false);
    }

    public function testDirectLinksLeadToConfirmation(): void
    {
        $this->actingAs($this->buyer);
        $view = route('downs.view', ['id' => $this->down->id]);

        $this->get($this->downloadUrl())->assertRedirect($view);
        $this->get(route('downs.download-link', ['id' => $this->down->id, 'lid' => 0]))->assertRedirect($view);
        $this->get(route('downs.zip', ['id' => $this->down->id, 'fid' => $this->zip->id]))->assertForbidden();
        $this->assertSame(0, $this->down->refresh()->loads);

        $this->post(route('adult'));
        $this->get($this->downloadUrl())->assertOk();
    }

    public function testContentIsOpenWhenConfirmedOrDisabled(): void
    {
        $this->buyer->update(['adult_at' => now()]);
        $this->actingAs($this->buyer);

        foreach ($this->pages() as $url => $content) {
            $this->assertStringContainsString('Секретное', $content, $url);
        }

        auth()->logout();
        $this->overrideSetting('adult_content', AdultService::DISABLED);

        foreach ($this->pages() as $url => $content) {
            $this->assertStringContainsString('Секретное', $content, $url);
            $this->assertStringNotContainsString('18+', $content, $url);
        }
    }

    public function testPurchaseNeedsConfirmedAge(): void
    {
        $this->down->update(['price' => 105]);
        $buy = route('downs.buy', ['id' => $this->down->id]);

        $this->actingAs($this->buyer)->get($this->down->getViewUrl())->assertOk()->assertDontSee($buy);
        $this->post($buy, ['price' => 105])->assertSessionHasErrors('price');
        $this->assertSame(500, $this->buyer->refresh()->money);

        $this->buyer->update(['adult_at' => now()]);
        $this->get($this->down->getViewUrl())->assertSee($buy);
        $this->post($buy, ['price' => 105])->assertSessionHasNoErrors();
        $this->assertSame(395, $this->buyer->refresh()->money);
    }

    public function testAuthorSetsAndRemovesMark(): void
    {
        $data = ['category_id' => $this->down->category_id, 'title' => 'Новая загрузка', 'text' => '<p>Описание новой загрузки</p>', 'links' => ['https://example.com/new.zip']];

        $this->actingAs($this->author)->get(route('downs.create'))->assertOk()->assertSee('name="adult"', false);
        $this->post(route('downs.create'), $data + ['adult' => 1])->assertSessionHasNoErrors();
        $down = Down::query()->where('title', 'Новая загрузка')->firstOrFail();
        $this->assertTrue($down->adult);

        $this->post(route('downs.edit', ['id' => $down->id]), $data + ['adult' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($down->refresh()->adult);
    }

    /**
     * Все места, где выводится содержимое загрузки
     *
     * @return array<string, string>
     */
    private function pages(): array
    {
        $pages = [];

        foreach ([$this->down->getViewUrl(), route('loads.rss'), '/api/downs/' . $this->down->id, '/api/downs'] as $url) {
            // В json кириллица приходит кодами \uXXXX, а слеши экранированы
            $content = (string) preg_replace_callback('/\\\\u([0-9a-f]{4})/i', static fn (array $m): string => mb_chr((int) hexdec($m[1])), (string) $this->get($url)->assertOk()->getContent());
            $pages[$url] = str_replace('\/', '/', $content);
        }

        /** @var Model $post */
        $post = Down::query()->with('user', 'files', 'category.parent')->findOrFail($this->down->id);

        return $pages + [
            'лента' => (new FeedService())->render(new Collection([$post]))->implode(''),
            'поиск' => view('load::search/_downs', compact('post'))->render(),
        ];
    }

    private function downloadUrl(): string
    {
        return route('downs.download', ['id' => $this->down->id, 'fid' => $this->zip->id]);
    }

    private function attach(string $extension, string $mime): File
    {
        $path = '/uploads/files/paid-test.' . $extension;
        file_put_contents(public_path($path), 'test');
        $this->paths[] = $path;

        return File::factory()->create([
            'relate_id'   => $this->down->id,
            'relate_type' => Down::$morphName,
            'path'        => $path,
            'name'        => 'name.' . $extension,
            'size'        => 4,
            'extension'   => $extension,
            'mime_type'   => $mime,
            'user_id'     => $this->author->id,
        ]);
    }
}
