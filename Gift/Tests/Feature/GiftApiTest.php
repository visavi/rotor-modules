<?php

namespace Modules\Gift\Tests\Feature;

use App\Models\User;
use App\Services\CaptchaService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Modules\Gift\Models\Gift;
use Modules\Gift\Models\GiftsUser;
use Tests\ModuleTestCase;

class GiftApiTest extends ModuleTestCase
{
    protected string $moduleName = 'Gift';

    private User $user;

    private User $recipient;

    private Gift $gift;

    protected function setUp(): void
    {
        parent::setUp();

        // Настройки читаются до migrate:fresh и держатся в памяти — задаём явно
        $this->overrideSetting('gift_per_page', 24);
        $this->overrideSetting('gift_days', 365);
        $this->overrideSetting('gift_max_users', 10);
        $this->overrideSetting('privatprotect', 0);
        $this->overrideSetting('floodstime', 0);

        $this->user = User::factory()->create(['apikey' => Str::random(32), 'money' => 500]);
        $this->recipient = User::factory()->create();

        $this->gift = Gift::factory()->create([
            'name'       => 'Букет',
            'path'       => '/uploads/gifts/flowers.png',
            'price'      => 100,
            'created_at' => now(),
        ]);
    }

    public function testCatalogIsOpenForGuests(): void
    {
        // Каталог наполняется через админку, в базе уже могут быть свои подарки
        Gift::query()->whereKeyNot($this->gift->id)->delete();

        $response = $this->getJson('/api/gifts')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Букет')
            ->assertJsonPath('data.0.price', 100);

        $this->assertSame(url('/uploads/gifts/flowers.png'), $response->json('data.0.url'));
    }

    public function testSendRequiresToken(): void
    {
        $this->postJson('/api/gifts/' . $this->gift->id . '/send', ['users' => [$this->recipient->login]])
            ->assertStatus(400);
    }

    public function testGiftIsSent(): void
    {
        $this->postJson('/api/gifts/' . $this->gift->id . '/send', [
            'users' => [$this->recipient->login],
            'text'  => 'С праздником!',
        ], $this->headers())
            ->assertStatus(201)
            ->assertJsonPath('money', 400);

        $this->assertDatabaseHas('gifts_users', [
            'gift_id'      => $this->gift->id,
            'user_id'      => $this->recipient->id,
            'send_user_id' => $this->user->id,
        ]);

        // Получателю приходит уведомление в приват
        $this->assertSame(1, $this->recipient->fresh()->getCountMessages());
    }

    public function testGiftIsSentToSeveralUsers(): void
    {
        $second = User::factory()->create();

        $this->postJson('/api/gifts/' . $this->gift->id . '/send', [
            'users' => [$this->recipient->login, $second->login],
        ], $this->headers())
            ->assertStatus(201)
            // Списывается за каждого получателя
            ->assertJsonPath('money', 300);

        $this->assertDatabaseCount('gifts_users', 2);
        $this->assertSame(1, $this->recipient->fresh()->getCountMessages());
        $this->assertSame(1, $second->fresh()->getCountMessages());
    }

    public function testUnknownRecipientBlocksWholeSend(): void
    {
        $this->postJson('/api/gifts/' . $this->gift->id . '/send', [
            'users' => [$this->recipient->login, 'nobody'],
        ], $this->headers())->assertStatus(422)->assertJsonValidationErrors('users');

        $this->assertDatabaseCount('gifts_users', 0);
    }

    public function testTooManyRecipientsAreRejected(): void
    {
        $logins = User::factory()
            ->count((int) setting('gift_max_users') + 1)
            ->create()
            ->pluck('login')
            ->all();

        $this->postJson('/api/gifts/' . $this->gift->id . '/send', [
            'users' => $logins,
        ], $this->headers())->assertStatus(422)->assertJsonValidationErrors('users');

        $this->assertDatabaseCount('gifts_users', 0);
    }

    public function testGiftNeedsMoney(): void
    {
        $this->user->update(['money' => 10]);

        $this->postJson('/api/gifts/' . $this->gift->id . '/send', [
            'users' => [$this->recipient->login],
        ], $this->headers())->assertStatus(422)->assertJsonValidationErrors('money');

        $this->assertDatabaseCount('gifts_users', 0);
        $this->assertSame(10, $this->user->fresh()->money);
    }

    public function testUnknownGiftIsNotFound(): void
    {
        $this->postJson('/api/gifts/999999/send', ['users' => [$this->recipient->login]], $this->headers())
            ->assertStatus(404);
    }

    public function testUnknownRecipientIsRejected(): void
    {
        $this->postJson('/api/gifts/' . $this->gift->id . '/send', ['users' => ['nobody']], $this->headers())
            ->assertStatus(422)
            ->assertJsonValidationErrors('users');
    }

    public function testMarkupIsNotCountedInLength(): void
    {
        $this->postJson('/api/gifts/' . $this->gift->id . '/send', [
            'users' => [$this->recipient->login],
            'text'  => '<p><strong>' . str_repeat('а', 990) . '</strong></p>',
        ], $this->headers())->assertStatus(201);
    }

    public function testUserGiftsAreListed(): void
    {
        GiftsUser::factory()->create([
            'gift_id'      => $this->gift->id,
            'user_id'      => $this->recipient->id,
            'send_user_id' => $this->user->id,
            'text'         => 'С праздником!',
            'created_at'   => now(),
            'deleted_at'   => now()->addDays(30),
        ]);

        $this->getJson('/api/gifts/' . $this->recipient->login)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Букет')
            ->assertJsonPath('data.0.sender.login', $this->user->login)
            ->assertJsonPath('user.login', $this->recipient->login);
    }

    public function testExpiredGiftIsHidden(): void
    {
        GiftsUser::factory()->create([
            'gift_id'      => $this->gift->id,
            'user_id'      => $this->recipient->id,
            'send_user_id' => $this->user->id,
            'text'         => 'Старый подарок',
            'created_at'   => now()->subYears(2),
            'deleted_at'   => now()->subDay(),
        ]);

        $this->getJson('/api/gifts/' . $this->recipient->login)
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    private function headers(): array
    {
        return ['Authorization' => 'Bearer ' . $this->user->apikey];
    }

    public function testNewcomerNeedsCaptcha(): void
    {
        $this->overrideSetting('privatprotect', 50);
        $this->overrideSetting('captcha_type', 'graphical');
        $this->user->update(['point' => 10]);
        Cache::put(CaptchaService::CACHE_PREFIX . 'key', 'abcd', 60);
        $url = '/api/gifts/' . $this->gift->id . '/send';
        $payload = ['users' => [$this->recipient->login]];

        $this->postJson($url, $payload, $this->headers())->assertStatus(422)->assertJsonValidationErrorFor('protect');
        $this->postJson($url, $payload + ['captcha_key' => 'key', 'protect' => 'abcd'], $this->headers())->assertStatus(201);
    }
}
