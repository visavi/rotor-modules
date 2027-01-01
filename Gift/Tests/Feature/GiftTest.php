<?php

namespace Modules\Gift\Tests\Feature;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Modules\Gift\Models\Gift;
use Modules\Gift\Models\GiftsUser;
use Modules\Gift\Services\GiftService;
use Tests\ModuleTestCase;

class GiftTest extends ModuleTestCase
{
    protected string $moduleName = 'Gift';

    private User $user;

    private User $recipient;

    private Gift $gift;

    protected function setUp(): void
    {
        parent::setUp();

        $this->overrideSetting('gift_per_page', 24);
        $this->overrideSetting('gift_days', 365);
        $this->overrideSetting('gift_max_users', 10);
        $this->overrideSetting('privatprotect', 0);
        $this->overrideSetting('floodstime', 0);

        $this->user = User::factory()->create(['money' => 500]);
        $this->recipient = User::factory()->create();

        $this->gift = Gift::factory()->create([
            'name'       => 'Букет',
            'path'       => '/uploads/gifts/flowers.png',
            'price'      => 100,
            'created_at' => now(),
        ]);
    }

    public function testSendFormOpens(): void
    {
        $this->actingAs($this->user)
            ->get('/gifts/send/' . $this->gift->id . '?user=' . $this->recipient->login)
            ->assertOk()
            ->assertSee('value="' . $this->recipient->login . '"', false);
    }

    public function testIndexWithArrayUserOpens(): void
    {
        // Массив вместо строки в адресе раньше ронял страницу с 500
        $this->get('/gifts?user[]=' . $this->recipient->login)->assertOk();
    }

    public function testCatalogHasFixedColumns(): void
    {
        // Число колонок задано под каждую ширину экрана: 24 подарка делятся на 2, 3, 4 и 6,
        // поэтому ряды страницы полные. Колонки по ширине картинки обрывали последний ряд
        $this->get('/gifts')
            ->assertOk()
            ->assertSee('row row-cols-2 row-cols-sm-3 row-cols-md-4 row-cols-lg-6', false);
    }

    public function testGiftsWithSamePriceDoNotRepeatOnPages(): void
    {
        $this->overrideSetting('gift_per_page', 12);
        Gift::factory()->count(40)->create(['price' => 100]);

        $ids = [];
        foreach (range(1, 4) as $page) {
            $gifts = $this->get('/gifts?page=' . $page)->assertOk()->viewData('gifts');
            $ids = [...$ids, ...array_column($gifts->items(), 'id')];
        }

        $this->assertSame(Gift::query()->orderBy('price')->orderBy('id')->limit(48)->pluck('id')->all(), $ids);
    }

    public function testGuestCannotSend(): void
    {
        $this->get('/gifts/send/' . $this->gift->id)->assertForbidden();
        $this->post('/gifts/send/' . $this->gift->id, ['users' => [$this->recipient->login]])->assertForbidden();
    }

    public function testGiftIsSentOnceToRepeatedLogin(): void
    {
        $this->actingAs($this->user)
            ->post('/gifts/send/' . $this->gift->id, [
                'users' => [$this->recipient->login, $this->recipient->login],
                'text'  => '<p>С праздником!</p>',
            ])
            ->assertRedirect('gifts')
            ->assertSessionHas('success');

        $this->assertDatabaseHas('gifts_users', [
            'gift_id'      => $this->gift->id,
            'user_id'      => $this->recipient->id,
            'send_user_id' => $this->user->id,
            'text'         => '<p>С праздником!</p>',
        ]);
        $this->assertDatabaseCount('gifts_users', 1);
        $this->assertSame(400, $this->user->fresh()->money);
    }

    public function testUnknownRecipientIsShownUnderUsers(): void
    {
        $this->actingAs($this->user)
            ->post('/gifts/send/' . $this->gift->id, ['users' => [$this->recipient->login, 'nobody']])
            ->assertSessionHasErrors('users');

        $this->assertDatabaseCount('gifts_users', 0);
    }

    public function testLongTextIsRejected(): void
    {
        $this->actingAs($this->user)
            ->post('/gifts/send/' . $this->gift->id, [
                'users' => [$this->recipient->login],
                'text'  => str_repeat('а', 1001),
            ])
            ->assertSessionHasErrors('text');

        $this->assertDatabaseCount('gifts_users', 0);
    }

    public function testNotEnoughMoney(): void
    {
        $this->user->update(['money' => 150]);
        $second = User::factory()->create();

        $this->actingAs($this->user)
            ->post('/gifts/send/' . $this->gift->id, ['users' => [$this->recipient->login, $second->login]])
            ->assertSessionHasErrors('money');

        $this->assertDatabaseCount('gifts_users', 0);
        $this->assertSame(150, $this->user->fresh()->money);
    }

    public function testStaleBalanceDoesNotGoNegative(): void
    {
        // Запрос проверил баланс, а параллельный уже его потратил
        $stale = $this->user->fresh();
        $this->user->update(['money' => 50]);

        try {
            app(GiftService::class)->send($stale, $this->gift, new Collection([$this->recipient]), '');
            $this->fail('Подарок ушёл без денег');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('money', $e->errors());
        }

        $this->assertSame(50, $this->user->fresh()->money);
        $this->assertDatabaseCount('gifts_users', 0);
    }

    public function testAdminListFillsRows(): void
    {
        // Подарок занимает две ячейки: 3 подарка в ряду на широком экране, 2 на узком.
        // 48 делится на оба, при 50 последний ряд обрывался
        $this->actingAs(User::factory()->create(['level' => User::BOSS]))
            ->get('/admin/gifts')
            ->assertOk()
            ->assertViewHas('gifts', static fn ($gifts) => $gifts->perPage() === 48);
    }

    public function testDashboardLinksToAdminForBossOnly(): void
    {
        $url = 'href="' . route('admin.gifts.index') . '"';

        // Плитка и виджет
        $html = (string) $this->actingAs(User::factory()->create(['level' => User::BOSS]))
            ->get('/admin')->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, $url));

        $this->actingAs(User::factory()->create(['level' => User::ADMIN]))
            ->get('/admin')->assertOk()->assertDontSee($url, false);
    }

    public function testBossSavesPrices(): void
    {
        $boss = User::factory()->create(['level' => User::BOSS]);

        $this->actingAs($boss)
            ->post('/admin/gifts', ['gifts' => [$this->gift->id => 'дорого']])
            ->assertSessionHasErrors('gifts.' . $this->gift->id);

        $this->actingAs($boss)
            ->post('/admin/gifts', ['gifts' => [$this->gift->id => 250]])
            ->assertRedirect('admin/gifts')
            ->assertSessionHas('success');

        $this->assertSame(250, (int) $this->gift->fresh()->price);
    }

    public function testBossDeletesUserGift(): void
    {
        $boss = User::factory()->create(['level' => User::BOSS]);
        $given = GiftsUser::factory()->create([
            'gift_id'      => $this->gift->id,
            'user_id'      => $this->recipient->id,
            'send_user_id' => $this->user->id,
            'text'         => '',
            'created_at'   => now(),
            'deleted_at'   => now()->addDays(30),
        ]);

        $this->actingAs($boss)
            ->delete('/admin/gifts/' . $given->id)
            ->assertRedirect('gifts/' . $this->recipient->login)
            ->assertSessionHas('success');

        $this->assertNull($given->fresh());

        $this->actingAs($boss)
            ->delete('/admin/gifts/' . $given->id)
            ->assertSessionHasErrors();
    }

    public function testDeleteRedirectsToOwnerNotRequestLogin(): void
    {
        // Логин брался из запроса: массив в user ронял удаление с ошибкой 500
        $boss = User::factory()->create(['level' => User::BOSS]);
        $given = GiftsUser::factory()->create([
            'gift_id'      => $this->gift->id,
            'user_id'      => $this->recipient->id,
            'send_user_id' => $this->user->id,
            'text'         => '',
            'created_at'   => now(),
            'deleted_at'   => now()->addDays(30),
        ]);

        $this->actingAs($boss)
            ->delete('/admin/gifts/' . $given->id, ['user' => ['x']])
            ->assertRedirect('gifts/' . $this->recipient->login)
            ->assertSessionHas('success');
    }

    public function testGiftsInRowAreFlood(): void
    {
        // Разные подарки — разные адреса, пауза должна быть общей
        $this->overrideSetting('floodstime', 30);
        $other = Gift::factory()->create(['price' => 1, 'created_at' => now()]);
        $payload = ['users' => [$this->recipient->login], 'text' => 'Реклама'];

        $this->actingAs($this->user)->post('/gifts/send/' . $this->gift->id, $payload)->assertSessionHasNoErrors();
        $this->post('/gifts/send/' . $other->id, $payload)->assertSessionHasErrors('text');

        $this->assertDatabaseCount('gifts_users', 1);

        $this->travel(31)->seconds();
        $this->post('/gifts/send/' . $other->id, $payload)->assertSessionHasNoErrors();
    }

    public function testNewcomerNeedsCaptcha(): void
    {
        $this->overrideSetting('privatprotect', 50);
        $this->overrideSetting('captcha_type', 'graphical');
        $this->user->update(['point' => 10]);
        $url = '/gifts/send/' . $this->gift->id;

        $this->actingAs($this->user)->get($url)->assertOk()->assertSee('name="protect"', false);

        $this->withSession(['protect' => 'abcd'])
            ->post($url, ['users' => [$this->recipient->login], 'protect' => 'wrong'])
            ->assertSessionHasErrors('protect');

        $this->withSession(['protect' => 'abcd'])
            ->post($url, ['users' => [$this->recipient->login], 'protect' => 'abcd'])
            ->assertSessionHasNoErrors();
    }

    public function testAdministrationNeedsNoCaptcha(): void
    {
        $this->overrideSetting('privatprotect', 50);
        $this->overrideSetting('captcha_type', 'graphical');
        $this->user->update(['point' => 10, 'level' => User::ADMIN]);
        $url = '/gifts/send/' . $this->gift->id;

        $this->actingAs($this->user)->get($url)->assertOk()->assertDontSee('name="protect"', false);
        $this->post($url, ['users' => [$this->recipient->login]])->assertSessionHasNoErrors();
    }

    public function testRecipientDeletesOwnGift(): void
    {
        $given = $this->giveGift();

        // Даритель и посторонний чужой подарок не видят и не удаляют
        $this->actingAs($this->user)->get('/gifts/' . $this->recipient->login)->assertOk()->assertDontSee('name="_method"', false);
        $this->delete('/gifts/' . $given->id)->assertSessionHasErrors();
        $this->assertModelExists($given);

        $this->actingAs($this->recipient)
            ->get('/gifts/' . $this->recipient->login)
            ->assertOk()
            ->assertSee(route('gifts.delete', ['id' => $given->id]), false);
        $this->delete('/gifts/' . $given->id)
            ->assertRedirect('gifts/' . $this->recipient->login)
            ->assertSessionHas('success');
        $this->assertModelMissing($given);
    }

    public function testGuestCannotDeleteGift(): void
    {
        $given = $this->giveGift();

        $this->delete('/gifts/' . $given->id)->assertForbidden();
        $this->assertModelExists($given);
    }

    public function testModeratorDeletesGiftButNotPrices(): void
    {
        $given = $this->giveGift();
        $moder = User::factory()->create(['level' => User::MODER]);
        $editor = User::factory()->create(['level' => User::EDITOR]);

        // Редактору удаление недоступно, поэтому и кнопки нет
        $this->actingAs($editor)->get('/gifts/' . $this->recipient->login)->assertOk()->assertDontSee('name="_method"', false);
        $this->delete('/admin/gifts/' . $given->id)->assertForbidden();

        $this->actingAs($moder)
            ->get('/gifts/' . $this->recipient->login)
            ->assertOk()
            ->assertSee(route('admin.gifts.delete', ['id' => $given->id]), false);
        $this->get('/admin/gifts')->assertForbidden();
        $this->post('/admin/gifts', ['gifts' => [$this->gift->id => 1]])->assertForbidden();

        $this->delete('/admin/gifts/' . $given->id)->assertSessionHas('success');
        $this->assertModelMissing($given);
    }

    private function giveGift(): GiftsUser
    {
        return GiftsUser::factory()->create([
            'gift_id'      => $this->gift->id,
            'user_id'      => $this->recipient->id,
            'send_user_id' => $this->user->id,
            'text'         => 'Подпись',
            'created_at'   => now(),
            'deleted_at'   => now()->addDays(30),
        ]);
    }
}
