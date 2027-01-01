<?php

namespace Modules\Load\Tests\Feature;

use App\Http\Resources\FeedResource;
use App\Models\File;
use App\Models\Message;
use App\Models\Setting;
use App\Models\User;
use App\Services\FeedService;
use App\Support\Registry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Load\Models\Down;
use Modules\Load\Models\DownPurchase;
use Modules\Load\Models\Load;
use Modules\Load\Services\DownPurchaseService;
use Tests\ModuleTestCase;

class PaidDownTest extends ModuleTestCase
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

        $this->overrideSetting('down_paid', 1);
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
        $this->buyer = User::factory()->create(['money' => 500, 'apikey' => Str::random(32)]);

        $this->down = Down::factory()->create([
            'category_id' => Load::factory()->create()->id,
            'user_id'     => $this->author->id,
            'active'      => true,
            'links'       => ['https://example.com/secret.zip'],
            'price'       => 105,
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

    public function testPurchaseOpensFilesAndPaysAuthor(): void
    {
        $this->actingAs($this->buyer)
            ->post(route('downs.buy', ['id' => $this->down->id]), ['price' => 105])
            ->assertRedirect(route('downs.view', ['id' => $this->down->id]))
            ->assertSessionHas('success');

        // Комиссия 10%: дробная монета остаётся сайту
        $this->assertSame(395, $this->buyer->fresh()->money);
        $this->assertSame(94, $this->author->fresh()->money);
        $this->assertDatabaseHas('down_purchases', [
            'down_id' => $this->down->id, 'user_id' => $this->buyer->id, 'author_id' => $this->author->id, 'price' => 105, 'income' => 94,
        ]);

        $this->get($this->downloadUrl())->assertOk();
        $this->get(route('downs.download-link', ['id' => $this->down->id, 'lid' => 0]))->assertRedirect('https://example.com/secret.zip');
        $this->get($this->down->getViewUrl())->assertOk()->assertSee($this->downloadUrl())->assertSee('paid-test.mp4');

        // Видео не только играет в слайдере, но и скачивается
        $video = File::query()->where('relate_id', $this->down->id)->where('extension', 'mp4')->firstOrFail();
        $this->get($this->down->getViewUrl())->assertSee(route('downs.download', ['id' => $this->down->id, 'fid' => $video->id]));

        // Новая цена купившего не касается
        $this->down->update(['price' => 900]);
        $this->get($this->downloadUrl())->assertOk();
    }

    public function testAuthorIsNotifiedAboutPurchase(): void
    {
        (require base_path('modules/Load/database/migrations/2027_01_01_000003_insert_down_purchase_notice.php'))->up();
        $this->down->update(['price' => 101]);
        $service = app(DownPurchaseService::class);

        // Отказ в покупке письма не шлёт
        try {
            $service->buy($this->buyer, $this->down, 5);
            $this->fail('Покупка по старой цене должна быть отклонена');
        } catch (ValidationException) {
            $this->assertSame(0, $this->author->getCountNewMessages());
        }

        $service->buy($this->buyer, $this->down, 101);

        $this->assertSame(1, $this->author->getCountNewMessages());
        $text = (string) Message::query()->latest('id')->firstOrFail()->text;
        $this->assertStringContainsString('@' . $this->buyer->login, $text);
        $this->assertStringContainsString($this->down->getViewUrl(false), $text);
        $this->assertStringContainsString(plural(101, setting('moneyname')), $text);
        $this->assertStringContainsString(plural(90, setting('moneyname')), $text);
        $this->assertStringNotContainsString('%', $text);
    }

    public function testFilesAreClosedBeforePurchase(): void
    {
        $this->actingAs($this->buyer);
        $view = route('downs.view', ['id' => $this->down->id]);

        $this->get($this->downloadUrl())->assertRedirect($view);
        $this->get(route('downs.download-link', ['id' => $this->down->id, 'lid' => 0]))->assertRedirect($view);
        $this->get(route('downs.zip', ['id' => $this->down->id, 'fid' => $this->zip->id]))->assertForbidden();
        $this->get(route('downs.zip-view', ['id' => $this->down->id, 'fid' => $this->zip->id, 'zid' => 0]))->assertForbidden();

        $this->assertNoPaidPaths($this->get($view)->assertOk()->assertSee(route('downs.buy', ['id' => $this->down->id]))->getContent() ?: '');
        $this->assertSame(0, $this->down->fresh()->loads);
    }

    public function testListsDoNotLeakPaidFiles(): void
    {
        foreach ([null, $this->buyer] as $user) {
            $user && $this->actingAs($user);

            $this->assertNoPaidPaths($this->get(route('loads.rss'))->assertOk()->getContent() ?: '');

            $feed = new FeedService();
            /** @var Model $post */
            $post = Down::query()->with('user', 'files', 'category.parent')->findOrFail($this->down->id);
            $html = $feed->render(new Collection([$post]))->implode('');
            $this->assertStringContainsString($this->down->title, $html);
            $this->assertNoPaidPaths($html);

            $json = (string) json_encode(FeedResource::make($post)->resolve(), JSON_UNESCAPED_SLASHES);
            $this->assertStringContainsString('"is_locked":true', $json);
            $this->assertNoPaidPaths($json);
        }
    }

    public function testGuestIsSentToLoginEvenWithGuestDownload(): void
    {
        $this->get($this->downloadUrl())->assertRedirect(route('login'));
        $this->get(route('downs.download-link', ['id' => $this->down->id, 'lid' => 0]))->assertRedirect(route('login'));
        $this->get($this->down->getViewUrl())->assertOk()->assertDontSee(route('downs.buy', ['id' => $this->down->id]));
        $this->post(route('downs.buy', ['id' => $this->down->id]), ['price' => 105]);

        $this->assertDatabaseCount('down_purchases', 0);
    }

    public function testAuthorAndAdminDownloadForFree(): void
    {
        foreach ([$this->author, User::factory()->create(['level' => User::ADMIN])] as $user) {
            $this->actingAs($user)->get($this->downloadUrl())->assertOk();
            $this->post(route('downs.buy', ['id' => $this->down->id]), ['price' => 105])->assertSessionHasErrors('price');
        }

        $this->assertDatabaseCount('down_purchases', 0);
    }

    public function testRefusedPurchaseChargesNothing(): void
    {
        $url = route('downs.buy', ['id' => $this->down->id]);
        $this->actingAs($this->buyer);

        // Цена изменилась, пока страница была открыта
        $this->post($url, ['price' => 50])->assertSessionHasErrors('price');

        $this->down->update(['price' => 501]);
        $this->post($url, ['price' => 501])->assertSessionHasErrors('price');

        $this->down->update(['price' => 0]);
        $this->post($url, ['price' => 0])->assertSessionHasErrors('price');

        $this->assertSame(500, $this->buyer->fresh()->money);
        $this->assertDatabaseCount('down_purchases', 0);
    }

    public function testSecondPurchaseIsNotCharged(): void
    {
        app(DownPurchaseService::class)->buy($this->buyer, $this->down, 105);

        try {
            app(DownPurchaseService::class)->buy($this->buyer, $this->down, 105);
            $this->fail('Вторая покупка должна быть отклонена');
        } catch (ValidationException) {
            $this->assertSame(395, $this->buyer->fresh()->money);
            $this->assertDatabaseCount('down_purchases', 1);
        }
    }

    public function testAuthorPricesPublishedDown(): void
    {
        $url = route('downs.price', ['id' => $this->down->id]);
        $this->down->update(['price' => 0]);

        $this->actingAs($this->buyer)->post($url, ['price' => 70])->assertForbidden();

        $this->actingAs($this->author)->get($this->down->getViewUrl())->assertSee($url);
        $this->post($url, ['price' => 70])->assertSessionHas('success');
        $this->assertSame(70, $this->down->fresh()->price);

        foreach ([-1, 1001, 'abc'] as $price) {
            $this->post($url, ['price' => $price])->assertSessionHasErrors('price');
        }

        $this->post($url, ['price' => ''])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->down->fresh()->price);
    }

    public function testPriceNeedsSomethingToSell(): void
    {
        $url = route('downs.price', ['id' => $this->down->id]);
        $edit = route('admin.downs.edit', ['id' => $this->down->id]);
        $this->down->update(['links' => null, 'price' => 0]);
        File::query()->where('relate_id', $this->down->id)->where('extension', '!=', 'jpg')->update(['relate_id' => 999999]);

        // Одни картинки: цену не принимают ни страница автора, ни правка, а бесплатно — можно
        $this->actingAs($this->author)->get($this->down->getViewUrl())->assertOk()->assertDontSee($url);
        $this->post($url, ['price' => 70])->assertSessionHasErrors('price');

        $this->actingAs(User::factory()->create(['level' => User::BOSS]));
        $this->post($edit, $this->payload(['price' => 70]))->assertSessionHasErrors('price');
        $this->post($edit, $this->payload(['price' => 0]))->assertSessionHasNoErrors();
        $this->post($edit, $this->payload(['price' => 70, 'links' => ['https://example.com/a.zip']]))->assertSessionHasNoErrors();
        $this->assertSame(70, $this->down->fresh()->price);

        // Цена, оставшаяся без товара, убирается на странице
        $this->down->fresh()->update(['links' => null]);
        $this->actingAs($this->author)->get($this->down->getViewUrl())->assertSee($url);
        $this->post($url, ['price' => 0])->assertSessionHas('success');
    }

    public function testPriceIsHiddenWhenFileIsDeletedLater(): void
    {
        $this->down->update(['links' => null]);
        // Вторая запись нужна, чтобы сработала защита от ленивой загрузки в списках
        $second = $this->down->replicate()->fill(['title' => 'Вторая загрузка', 'price' => 0]);
        $second->save();

        $pages = [
            route('loads.load', ['id' => $this->down->category_id]),
            route('downs.new-files'),
            route('downs.active-files', ['user' => $this->author->login]),
            $this->down->getViewUrl(),
        ];
        $this->actingAs($this->buyer);
        $price = plural(105, setting('moneyname'));

        foreach ($pages as $page) {
            $this->get($page)->assertOk()->assertSee($price);
        }

        File::query()->where('relate_id', $this->down->id)->where('extension', '!=', 'jpg')->update(['relate_id' => 999999]);

        foreach ($pages as $page) {
            $this->get($page)->assertOk()->assertDontSee($price);
        }

        $this->getJson('/api/downs/' . $this->down->id)->assertJsonPath('data.price', 0)->assertJsonPath('data.is_locked', false);
        $this->post(route('downs.buy', ['id' => $this->down->id]), ['price' => 105])->assertSessionHasErrors('price');
        $this->assertDatabaseCount('down_purchases', 0);

        $this->actingAs(User::factory()->create(['level' => User::BOSS]))
            ->get(route('admin.loads.load', ['id' => $this->down->category_id]))->assertOk()->assertDontSee($price);

        // Файл вернули — цена снова действует
        File::query()->whereKey($this->zip->id)->update(['relate_id' => $this->down->id]);
        $this->actingAs($this->buyer)->get($this->down->getViewUrl())->assertSee($price);
    }

    public function testVideoInsertedInTextIsNotSold(): void
    {
        $this->down->update(['links' => null, 'price' => 0]);
        File::query()->where('relate_id', $this->down->id)->whereIn('extension', ['zip', 'mp3'])->update(['relate_id' => 999999]);
        $text = '<p>' . str_repeat('Описание ', 10) . '<a href="/uploads/files/paid-test.mp4">видео</a></p>';
        $edit = route('admin.downs.edit', ['id' => $this->down->id]);

        $this->actingAs(User::factory()->create(['level' => User::BOSS]));
        $this->post($edit, $this->payload(['price' => 70, 'text' => $text]))->assertSessionHasErrors('price');
        $this->post($edit, $this->payload(['price' => 70]))->assertSessionHasNoErrors();
        $this->assertTrue($this->down->fresh()->isPaid());

        $this->down->fresh()->update(['text' => $text]);
        $this->assertFalse($this->down->fresh()->isPaid());
    }

    public function testNewDownStartedFromImage(): void
    {
        $this->overrideSetting('downupload', 1);
        $this->overrideSetting('floodstime', 0);
        $this->actingAs($this->author);
        File::query()->where('relate_id', $this->down->id)->where('extension', 'jpg')->update(['relate_id' => 0]);

        $this->post(route('downs.create'), $this->payload(['price' => 70]))->assertSessionHasErrors('price');

        // Картинка осталась ждать, файл добавлен последним
        $this->zip->update(['relate_id' => 0]);
        $this->post(route('downs.create'), $this->payload(['price' => 70]))->assertSessionHasNoErrors();

        $down = Down::query()->where('title', 'Платная загрузка')->firstOrFail();
        $this->assertSame(70, $down->price);
        $this->assertCount(2, $down->files);
    }

    public function testDisabledSettingKeepsOldPrices(): void
    {
        $this->overrideSetting('down_paid', 0);

        $this->actingAs($this->author)->post(route('downs.price', ['id' => $this->down->id]), ['price' => 0])->assertForbidden();
        $this->get($this->down->getViewUrl())->assertOk()->assertDontSee(route('downs.price', ['id' => $this->down->id]));

        // Правка без поля цены её не сбрасывает
        $this->actingAs(User::factory()->create(['level' => User::BOSS]));
        $this->get(route('admin.downs.edit', ['id' => $this->down->id]))->assertOk()->assertDontSee('name="price"', false);
        $this->post(route('admin.downs.edit', ['id' => $this->down->id]), $this->payload(['price' => 1]))->assertSessionHas('success');
        $this->assertSame(105, $this->down->fresh()->price);

        $this->get(route('admin.loads.index'))->assertOk()->assertDontSee(route('admin.downs.purchases'));

        $this->actingAs($this->buyer)->get($this->downloadUrl())->assertRedirect($this->down->getViewUrl());
        $this->post(route('downs.buy', ['id' => $this->down->id]), ['price' => 105])->assertSessionHas('success');

        // Продажи продолжаются — и история доступна
        $this->actingAs(User::factory()->create(['level' => User::BOSS]))
            ->get(route('admin.loads.index'))->assertSee(route('admin.downs.purchases'));
    }

    public function testAdminPricesExistingDownAndSeesPurchases(): void
    {
        $boss = User::factory()->create(['level' => User::BOSS]);
        app(DownPurchaseService::class)->buy($this->buyer, $this->down, 105);

        $this->actingAs($boss)
            ->get(route('admin.downs.edit', ['id' => $this->down->id]))->assertOk()->assertSee('name="price"', false);
        $this->post(route('admin.downs.edit', ['id' => $this->down->id]), $this->payload(['price' => 200]))->assertSessionHas('success');
        $this->assertSame(200, $this->down->fresh()->price);

        $this->get(route('admin.loads.index'))->assertOk()->assertSee(route('admin.downs.purchases'));
        $this->get(route('admin.downs.purchases'))->assertOk()->assertSee($this->down->fresh()->title)->assertSee($this->buyer->login);

        // История остаётся и после удаления загрузки
        $this->down->fresh()->delete();
        $this->get(route('admin.downs.purchases'))->assertOk()->assertSee('#' . $this->down->id);

        $this->actingAs($this->buyer)->get(route('admin.downs.purchases'))->assertForbidden();
        $this->assertSame(1, DownPurchase::query()->count());
    }

    public function testApiPurchase(): void
    {
        $headers = ['Authorization' => 'Bearer ' . $this->buyer->apikey];

        $locked = $this->getJson('/api/downs/' . $this->down->id, $headers)
            ->assertOk()
            ->assertJsonPath('data.price', 105)
            ->assertJsonPath('data.is_locked', true)
            ->assertJsonPath('data.can_download', false)
            ->assertJsonPath('data.files.0.download_url', null)
            ->assertJsonPath('data.files.0.archive_url', null)
            ->assertJsonPath('data.links.0.download_url', null)
            ->assertJsonCount(1, 'data.media');
        $this->assertNoPaidPaths((string) json_encode($locked->json(), JSON_UNESCAPED_SLASHES));

        $url = '/api/downs/' . $this->down->id . '/buy';
        $this->postJson($url, [], $headers)->assertStatus(422);
        $this->postJson($url, ['price' => 105], $headers)
            ->assertOk()
            ->assertJsonPath('down.is_locked', false)
            ->assertJsonPath('down.files.0.download_url', $this->downloadUrl());
        $this->postJson($url, ['price' => 105], $headers)->assertStatus(422);

        $this->assertSame(395, $this->buyer->fresh()->money);
    }

    public function testSettingsPageHasPaidFields(): void
    {
        // setUp() уже включил продажу, а проверяется значение свежей установки
        Setting::query()->where('name', 'down_paid')->delete();

        foreach (['2026_05_18_000001_insert_load_settings', '2027_01_01_000002_insert_load_paid_settings', '2027_01_01_000005_insert_down_moderation_setting'] as $migration) {
            (require base_path('modules/Load/database/migrations/' . $migration . '.php'))->up();
        }

        $this->actingAs(User::factory()->create(['level' => User::BOSS]));

        $this->get(route('load.settings'))->assertOk()->assertSee('sets[down_paid]', false)->assertSee('sets[down_paid_fee]', false);
        $this->assertSame('0', (string) Setting::query()->where('name', 'down_paid')->value('value'));
    }

    private function payload(array $attributes): array
    {
        return $attributes + [
            'category_id' => $this->down->category_id,
            'title'       => 'Платная загрузка',
            'text'        => '<p>' . str_repeat('Описание платной загрузки ', 10) . '</p>',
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

    private function assertNoPaidPaths(string $content): void
    {
        foreach (['zip', 'mp3', 'mp4'] as $extension) {
            $this->assertStringNotContainsString('paid-test.' . $extension, $content);
        }

        $this->assertStringNotContainsString('example.com/secret.zip', $content);
        $this->assertStringNotContainsString('/download/', $content);
    }
}
