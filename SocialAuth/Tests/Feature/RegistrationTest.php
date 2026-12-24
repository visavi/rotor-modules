<?php

declare(strict_types=1);

namespace Modules\SocialAuth\Tests\Feature;

use App\Models\BlackList;
use App\Models\Setting;
use App\Models\User;
use App\Services\UserService;
use App\Support\Hook;
use App\Support\Registry;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Modules\SocialAuth\Models\Social;
use Tests\ModuleTestCase;

class RegistrationTest extends ModuleTestCase
{
    protected string $moduleName = 'SocialAuth';

    protected function setUp(): void
    {
        parent::setUp();

        // Незафейканный запрос — ошибка теста, а не молчаливый поход в реальную сеть
        Http::preventStrayRequests();

        $this->seedSettings();
    }

    /**
     * Включает все провайдеры поверх дефолтных настроек
     */
    private function seedSettings(): void
    {
        $settings = [
            'openreg'      => 1,
            'captcha_type' => 'none',
        ];

        foreach (['google', 'github', 'yandex', 'vk'] as $provider) {
            $settings['social_' . $provider . '_enabled'] = 1;
            $settings['social_' . $provider . '_client_id'] = 'test-id';
            $settings['social_' . $provider . '_client_secret'] = 'test-secret';
        }

        foreach ($settings as $name => $value) {
            Setting::query()->updateOrInsert(['name' => $name], ['value' => $value]);
        }

        clearCache('settings');
    }

    /**
     * Имитирует callback провайдера с валидным state
     */
    private function hitCallback(string $provider): \Illuminate\Testing\TestResponse
    {
        return $this->withSession(['oauth_state' => 'st'])
            ->get("/auth/{$provider}/callback?state=st&code=authcode");
    }

    public function testNewUserRegistersViaGoogle(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token*'           => Http::response(['access_token' => 'tok']),
            'www.googleapis.com/oauth2/v2/userinfo*' => Http::response([
                'id'             => 'G-100',
                'email'          => 'john@example.com',
                'verified_email' => true,
                'name'           => 'John Doe',
            ]),
        ]);

        $response = $this->hitCallback('google');

        $response->assertRedirect('/');
        $this->assertAuthenticated();

        $user = User::query()->where('email', 'john@example.com')->first();
        $this->assertNotNull($user, 'Пользователь должен быть создан');
        $this->assertSame('john-doe', $user->login);
        // Пол провайдер не сообщает — не указан, а не мужской по умолчанию
        $this->assertNull($user->gender);

        $this->assertDatabaseHas('socials', [
            'user_id'     => $user->id,
            'provider'    => 'google',
            'provider_id' => 'G-100',
        ]);
    }

    public function testNewUserRegistersViaGithub(): void
    {
        Http::fake([
            'github.com/login/oauth/access_token*' => Http::response(['access_token' => 'tok']),
            'api.github.com/user*'                 => Http::response([
                'id'    => 555,
                'email' => 'octo@example.com',
                'login' => 'octocat',
            ]),
        ]);

        $response = $this->hitCallback('github');

        $response->assertRedirect('/');
        $this->assertAuthenticated();

        $user = User::query()->where('email', 'octo@example.com')->first();
        $this->assertNotNull($user);
        $this->assertDatabaseHas('socials', [
            'provider'    => 'github',
            'provider_id' => '555',
            'user_id'     => $user->id,
        ]);
    }

    public function testNewUserRegistersViaYandex(): void
    {
        Http::fake([
            'oauth.yandex.ru/token*' => Http::response(['access_token' => 'tok']),
            'login.yandex.ru/info*'  => Http::response([
                'id'            => 'YA-7',
                'default_email' => 'ya@example.com',
                'login'         => 'yauser',
            ]),
        ]);

        $response = $this->hitCallback('yandex');

        $response->assertRedirect('/');
        $this->assertAuthenticated();

        $user = User::query()->where('email', 'ya@example.com')->first();
        $this->assertNotNull($user);
        $this->assertDatabaseHas('socials', [
            'provider'    => 'yandex',
            'provider_id' => 'YA-7',
            'user_id'     => $user->id,
        ]);
    }

    public function testNewUserRegistersViaVk(): void
    {
        Http::fake([
            'id.vk.ru/oauth2/auth*' => Http::response([
                'access_token' => 'tok',
            ]),
            'id.vk.ru/oauth2/user_info*' => Http::response([
                'user' => [
                    'user_id'    => 999,
                    'email'      => 'vk@example.com',
                    'first_name' => 'VK',
                    'last_name'  => 'User',
                ],
            ]),
        ]);

        // VK ID присылает device_id в callback, code_verifier лежит в сессии (PKCE)
        $response = $this->withSession(['oauth_state' => 'st', 'oauth_code_verifier' => 'ver'])
            ->get('/auth/vk/callback?state=st&code=authcode&device_id=dev-1');

        $response->assertRedirect('/');
        $this->assertAuthenticated();

        $user = User::query()->where('email', 'vk@example.com')->first();
        $this->assertNotNull($user);
        $this->assertDatabaseHas('socials', [
            'provider'    => 'vk',
            'provider_id' => '999',
            'user_id'     => $user->id,
        ]);
    }

    public function testExistingSocialLogsInWithoutCreatingUser(): void
    {
        $user = User::factory()->create(['email' => 'exist@example.com']);
        $social = Social::factory()->create([
            'user_id'     => $user->id,
            'provider'    => 'google',
            'provider_id' => 'G-100',
            'token'       => 'old',
        ]);
        // Токен зашифрован прежним APP_KEY: после смены ключа его не прочитать
        Social::query()->whereKey($social->id)->toBase()->update(['token' => 'other-key']);

        $countBefore = User::query()->count();

        Http::fake([
            'oauth2.googleapis.com/token*'           => Http::response(['access_token' => 'newtok']),
            'www.googleapis.com/oauth2/v2/userinfo*' => Http::response([
                'id'             => 'G-100',
                'email'          => 'exist@example.com',
                'verified_email' => true,
                'name'           => 'Existing',
            ]),
        ]);

        $response = $this->hitCallback('google');

        $response->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->assertSame($countBefore, User::query()->count(), 'Новый пользователь не создаётся');
        $this->assertNotNull($social->fresh()->last_login_at, 'Вход через провайдера отмечается в last_login_at');
    }

    public function testUnconfirmedEmailIsNotAutolinked(): void
    {
        // Почту на сайте не подтверждают: аккаунт на чужой адрес мог завести кто угодно
        $this->overrideSetting('email_mode', UserService::EMAIL_REQUIRED);
        $user = User::factory()->create(['email' => 'link@example.com']);

        Http::fake([
            'oauth2.googleapis.com/token*'           => Http::response(['access_token' => 'tok']),
            'www.googleapis.com/oauth2/v2/userinfo*' => Http::response([
                'id'             => 'G-777',
                'email'          => 'link@example.com',
                'verified_email' => true,
                'name'           => 'Linker',
            ]),
        ]);

        $this->hitCallback('google')->assertRedirect('/login');

        $this->assertGuest();
        $this->assertDatabaseMissing('socials', ['user_id' => $user->id]);
    }

    public function testAutolinkByEmail(): void
    {
        $this->overrideSetting('email_mode', UserService::EMAIL_CONFIRM);
        $user = User::factory()->create(['email' => 'link@example.com']);
        $countBefore = User::query()->count();

        Http::fake([
            'oauth2.googleapis.com/token*'           => Http::response(['access_token' => 'tok']),
            'www.googleapis.com/oauth2/v2/userinfo*' => Http::response([
                'id'             => 'G-777',
                'email'          => 'link@example.com',
                'verified_email' => true,
                'name'           => 'Linker',
            ]),
        ]);

        $response = $this->hitCallback('google');

        $response->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->assertSame($countBefore, User::query()->count());
        $this->assertDatabaseHas('socials', [
            'user_id'     => $user->id,
            'provider'    => 'google',
            'provider_id' => 'G-777',
        ]);
    }

    public function testNoEmailRedirectsToCompleteForm(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token*'           => Http::response(['access_token' => 'tok']),
            'www.googleapis.com/oauth2/v2/userinfo*' => Http::response([
                'id'   => 'G-NOEMAIL',
                'name' => 'NoMail',
            ]),
        ]);

        $response = $this->hitCallback('google');

        $response->assertRedirect(route('social.complete'));
        $this->assertGuest();
        $response->assertSessionHas('social_pending');
        $this->assertDatabaseMissing('socials', ['provider_id' => 'G-NOEMAIL']);
    }

    /**
     * Адрес, который ядро не пропустит при обычной регистрации, считается неполученным,
     * даже если провайдер его подтвердил: пользователь вводит свой на форме
     */
    public function testNonAsciiProviderEmailRedirectsToCompleteForm(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token*'           => Http::response(['access_token' => 'tok']),
            'www.googleapis.com/oauth2/v2/userinfo*' => Http::response([
                'id'             => 'G-UNICODE',
                'email'          => 'vasya@почта.рф',
                'verified_email' => true,
                'name'           => 'Vasya',
            ]),
        ]);

        $response = $this->hitCallback('google');

        $response->assertRedirect(route('social.complete'));
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'vasya@почта.рф']);
        $this->assertDatabaseMissing('socials', ['provider_id' => 'G-UNICODE']);
    }

    /**
     * VK ID у аккаунтов без почты присылает в поле email номер телефона —
     * такой «адрес» не сохраняется, пользователь вводит свой на форме
     */
    public function testVkPhoneInsteadOfEmailRedirectsToCompleteForm(): void
    {
        Http::fake([
            'id.vk.ru/oauth2/auth*'      => Http::response(['access_token' => 'tok']),
            'id.vk.ru/oauth2/user_info*' => Http::response([
                'user' => [
                    'user_id'    => 1102480006,
                    'email'      => '380662908428',
                    'first_name' => 'VK',
                    'last_name'  => 'User',
                ],
            ]),
        ]);

        $response = $this->withSession(['oauth_state' => 'st', 'oauth_code_verifier' => 'ver'])
            ->get('/auth/vk/callback?state=st&code=authcode&device_id=dev-1');

        $response->assertRedirect(route('social.complete'));
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => '380662908428']);
        $this->assertDatabaseMissing('socials', ['provider_id' => '1102480006']);
    }

    public function testProviderEmailIsLowercased(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token*'           => Http::response(['access_token' => 'tok']),
            'www.googleapis.com/oauth2/v2/userinfo*' => Http::response([
                'id'             => 'G-UPPER',
                'email'          => 'John.Upper@Example.com',
                'verified_email' => true,
                'name'           => 'John Upper',
            ]),
        ]);

        $this->hitCallback('google')->assertRedirect('/');

        $this->assertSame('john.upper@example.com', User::query()->where('login', 'john-upper')->value('email'));
    }

    public function testCompleteRequiresCaptcha(): void
    {
        Setting::query()->where('name', 'captcha_type')->update(['value' => 'graphical']);
        clearCache('settings');
        $pending = ['social_pending' => ['provider' => 'google', 'provider_id' => 'G-CAPTCHA', 'token' => 'tok', 'name' => 'Captcha'], 'protect' => 'abc12'];
        $this->withoutMiddleware(PreventRequestForgery::class);

        $this->withSession($pending)->get(route('social.complete'))->assertOk()->assertSee('name="protect"', false);

        $this->withSession($pending)
            ->post(route('social.complete.post'), ['email' => 'captcha@example.com', 'protect' => 'wrong'])
            ->assertSessionHasErrors('protect');
        $this->assertDatabaseMissing('users', ['email' => 'captcha@example.com']);

        $this->withSession($pending)
            ->post(route('social.complete.post'), ['email' => 'captcha@example.com', 'protect' => 'abc12'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'captcha@example.com']);
    }

    public function testCompleteCreatesUser(): void
    {
        $response = $this->withoutMiddleware(PreventRequestForgery::class)
            ->withSession(['social_pending' => [
                'provider'    => 'google',
                'provider_id' => 'G-COMPLETE',
                'token'       => 'tok',
                'name'        => 'Manual Mail',
            ]])
            ->post(route('social.complete.post'), ['email' => 'manual@example.com']);

        $response->assertRedirect('/');
        $this->assertAuthenticated();

        $user = User::query()->where('email', 'manual@example.com')->first();
        $this->assertNotNull($user);
        $this->assertDatabaseHas('socials', [
            'user_id'     => $user->id,
            'provider'    => 'google',
            'provider_id' => 'G-COMPLETE',
        ]);
    }

    public function testRegistrationRunsModuleSaveHooks(): void
    {
        // Модули сохраняют свои данные нового пользователя через onRegisterSave — вход через соцсеть не исключение
        $registered = [];
        Registry::onRegisterSave(static function (User $user, Request $request) use (&$registered): void {
            $registered[] = $user->email;
        });

        Http::fake([
            'oauth2.googleapis.com/token*'           => Http::response(['access_token' => 'tok']),
            'www.googleapis.com/oauth2/v2/userinfo*' => Http::response([
                'id'             => 'G-HOOK',
                'email'          => 'hook@example.com',
                'verified_email' => true,
                'name'           => 'Hook User',
            ]),
        ]);

        $this->hitCallback('google')->assertRedirect('/');

        $this->withoutMiddleware(PreventRequestForgery::class)
            ->withSession(['social_pending' => [
                'provider'    => 'google',
                'provider_id' => 'G-HOOK-2',
                'token'       => 'tok',
                'name'        => 'Manual Hook',
            ]])
            ->post(route('social.complete.post'), ['email' => 'manual-hook@example.com'])
            ->assertRedirect('/');

        $this->assertSame(['hook@example.com', 'manual-hook@example.com'], $registered);
    }

    public function testCompleteRequiresConfirmationWhenSiteDoesNotTrustEmail(): void
    {
        Setting::query()->updateOrInsert(['name' => 'email_mode'], ['value' => 'confirm']);
        clearCache('settings');

        $response = $this->withoutMiddleware(PreventRequestForgery::class)
            ->withSession(['social_pending' => [
                'provider'    => 'google',
                'provider_id' => 'G-CONFIRM',
                'token'       => 'tok',
                'name'        => 'Needs Confirm',
            ]])
            ->post(route('social.complete.post'), ['email' => 'confirm@example.com']);

        $response->assertRedirect(route('verify'));

        $user = User::query()->where('email', 'confirm@example.com')->first();
        $this->assertNotNull($user);
        $this->assertSame(User::PENDED, $user->level, 'Аккаунт ждёт подтверждения почты');
        $this->assertNotEmpty($user->confirm_token, 'Токен подтверждения выписан');
    }

    public function testProviderEmailSkipsConfirmation(): void
    {
        Setting::query()->updateOrInsert(['name' => 'email_mode'], ['value' => 'confirm']);
        clearCache('settings');

        Http::fake([
            'oauth2.googleapis.com/token*'           => Http::response(['access_token' => 'tok']),
            'www.googleapis.com/oauth2/v2/userinfo*' => Http::response([
                'id'             => 'G-TRUSTED',
                'email'          => 'trusted@example.com',
                'verified_email' => true,
                'name'           => 'Trusted',
            ]),
        ]);

        $this->hitCallback('google')->assertRedirect('/');

        $user = User::query()->where('email', 'trusted@example.com')->first();
        $this->assertNotNull($user);
        $this->assertSame(User::USER, $user->level, 'Адрес подтверждён провайдером, письмо не нужно');
        $this->assertEmpty($user->confirm_token, 'Токен подтверждения не нужен');
    }

    public function testCompleteRejectsExistingEmail(): void
    {
        $victim = User::factory()->create(['email' => 'victim@example.com']);

        $response = $this->withoutMiddleware(PreventRequestForgery::class)
            ->withSession(['social_pending' => [
                'provider'    => 'google',
                'provider_id' => 'G-TAKEOVER',
                'token'       => 'tok',
                'name'        => 'Attacker',
            ]])
            ->post(route('social.complete.post'), ['email' => 'victim@example.com']);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertDatabaseMissing('socials', [
            'user_id'  => $victim->id,
            'provider' => 'google',
        ]);
    }

    /**
     * Адрес проверяется так же, как при обычной регистрации: без кириллицы,
     * иначе письмо подтверждения уйдёт только через сервер с SMTPUTF8
     */
    public function testCompleteRejectsNonAsciiEmail(): void
    {
        foreach (['Вася@example.com', 'vasya@почта.рф'] as $email) {
            $response = $this->withoutMiddleware(PreventRequestForgery::class)
                ->withSession(['social_pending' => [
                    'provider'    => 'google',
                    'provider_id' => 'G-UNICODE',
                    'token'       => 'tok',
                    'name'        => 'Vasya',
                ]])
                ->post(route('social.complete.post'), ['email' => $email]);

            $response->assertSessionHasErrors('email');
        }

        $this->assertGuest();
        $this->assertDatabaseMissing('socials', ['provider_id' => 'G-UNICODE']);
    }

    public function testBlacklistedEmailFromProviderBlocksRegistration(): void
    {
        BlackList::factory()->create([
            'type'       => 'email',
            'value'      => 'banned@example.com',
            'user_id'    => 0,
            'created_at' => now()->timestamp,
        ]);

        Http::fake([
            'oauth2.googleapis.com/token*'           => Http::response(['access_token' => 'tok']),
            'www.googleapis.com/oauth2/v2/userinfo*' => Http::response([
                'id'             => 'G-BAN',
                'email'          => 'banned@example.com',
                'verified_email' => true,
                'name'           => 'Banned Guy',
            ]),
        ]);

        $response = $this->hitCallback('google');

        $response->assertRedirect('login');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'banned@example.com']);
        $this->assertDatabaseMissing('socials', ['provider_id' => 'G-BAN']);
    }

    public function testBlacklistedDomainFromProviderBlocksRegistration(): void
    {
        BlackList::factory()->create([
            'type'       => 'domain',
            'value'      => 'spam.com',
            'user_id'    => 0,
            'created_at' => now()->timestamp,
        ]);

        Http::fake([
            'oauth2.googleapis.com/token*'           => Http::response(['access_token' => 'tok']),
            'www.googleapis.com/oauth2/v2/userinfo*' => Http::response([
                'id'             => 'G-DOMBAN',
                'email'          => 'guy@spam.com',
                'verified_email' => true,
                'name'           => 'Spam Guy',
            ]),
        ]);

        $response = $this->hitCallback('google');

        $response->assertRedirect('login');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'guy@spam.com']);
        $this->assertDatabaseMissing('socials', ['provider_id' => 'G-DOMBAN']);
    }

    public function testBlacklistedEmailBlocksCompleteForm(): void
    {
        BlackList::factory()->create([
            'type'       => 'email',
            'value'      => 'banned@example.com',
            'user_id'    => 0,
            'created_at' => now()->timestamp,
        ]);

        $response = $this->withoutMiddleware(PreventRequestForgery::class)
            ->withSession(['social_pending' => [
                'provider'    => 'google',
                'provider_id' => 'G-BAN2',
                'token'       => 'tok',
                'name'        => 'Manual Mail',
            ]])
            ->post(route('social.complete.post'), ['email' => 'banned@example.com']);

        // Блэклист email режется на уровне валидации CompleteRequest → возврат на форму с ошибкой
        $response->assertRedirect(route('social.complete'));
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'banned@example.com']);
        $this->assertDatabaseMissing('socials', ['provider_id' => 'G-BAN2']);
    }

    public function testBlacklistedLoginRegeneratesInsteadOfBlocking(): void
    {
        BlackList::factory()->create([
            'type'       => 'login',
            'value'      => 'john-doe',
            'user_id'    => 0,
            'created_at' => now()->timestamp,
        ]);

        Http::fake([
            'oauth2.googleapis.com/token*'           => Http::response(['access_token' => 'tok']),
            'www.googleapis.com/oauth2/v2/userinfo*' => Http::response([
                'id'             => 'G-LOGIN',
                'email'          => 'john@example.com',
                'verified_email' => true,
                'name'           => 'John Doe',
            ]),
        ]);

        $response = $this->hitCallback('google');

        $response->assertRedirect('/');
        $this->assertAuthenticated();

        $user = User::query()->where('email', 'john@example.com')->first();
        $this->assertNotNull($user, 'Пользователь должен быть создан');
        $this->assertSame('john-doe1', $user->login, 'Блэклист-логин должен перегенерироваться');
    }

    public function testInvalidStateRedirectsToLogin(): void
    {
        Http::fake();

        $response = $this->withSession(['oauth_state' => 'real'])
            ->get('/auth/google/callback?state=fake&code=authcode');

        $response->assertRedirect('login');
        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
    }

    public function testButtonsShowModuleNotice(): void
    {
        // Под кнопками модули выводят свои пометки, например согласие на обработку данных
        Hook::add('socialAuthNotice', static fn (): string => 'Пометка модуля');

        $this->get('/login')
            ->assertOk()
            ->assertSee('Пометка модуля');
    }

    public function testAccountPagesAreForUsersOnly(): void
    {
        $this->get('/social/accounts')->assertForbidden();
        $this->get('/social/google/link')->assertForbidden();
        $this->delete('/social/google/unlink')->assertForbidden();
    }

    public function testUserUnlinksOwnProvider(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        Social::factory()->create(['user_id' => $user->id, 'provider' => 'google', 'provider_id' => '1', 'token' => 't', 'last_login_at' => now()]);
        Social::factory()->create(['user_id' => $other->id, 'provider' => 'google', 'provider_id' => '2', 'token' => 't', 'last_login_at' => now()]);

        $this->actingAs($user)
            ->get('/social/accounts')
            ->assertOk();

        $this->actingAs($user)
            ->delete('/social/google/unlink')
            ->assertRedirect(route('social.accounts'));

        $this->assertDatabaseMissing('socials', ['user_id' => $user->id]);
        $this->assertDatabaseHas('socials', ['user_id' => $other->id]);
    }

    public function testAnswerWithoutIdIsRejected(): void
    {
        $user = User::factory()->create();
        Social::query()->create(['user_id' => $user->id, 'provider' => 'vk', 'provider_id' => '', 'token' => 'x']);

        // Ошибка с кодом 200: с пустым id гость попал бы в чужой аккаунт
        Http::fake([
            '*user_info*' => Http::response(['error' => 'invalid_token']),
            '*'           => Http::response(['access_token' => 'tok', 'id' => null]),
        ]);

        foreach (['vk', 'google', 'github', 'yandex'] as $provider) {
            $this->withSession(['oauth_state' => 'st', 'oauth_code_verifier' => 'v'])
                ->get("/auth/{$provider}/callback?state=st&code=authcode&device_id=d")
                ->assertRedirect('login')
                ->assertSessionHas('danger', __('social_auth::social_auth.provider_error'));

            $this->assertGuest();
        }
    }
}
