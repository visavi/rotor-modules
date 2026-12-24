<?php

declare(strict_types=1);

namespace Modules\SocialAuth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\BlackList;
use App\Models\User;
use App\Rules\EmailRule;
use App\Services\MailService;
use App\Services\UserService;
use App\Support\Registry;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Modules\SocialAuth\Http\Requests\CompleteRequest;
use Modules\SocialAuth\Models\Social;
use Modules\SocialAuth\Providers\AbstractOAuthProvider;
use Modules\SocialAuth\Providers\GithubProvider;
use Modules\SocialAuth\Providers\GoogleProvider;
use Modules\SocialAuth\Providers\VkProvider;
use Modules\SocialAuth\Providers\YandexProvider;
use RuntimeException;

class SocialAuthController extends Controller
{
    /** @var array<string, class-string<AbstractOAuthProvider>> */
    private array $providers = [
        'google' => GoogleProvider::class,
        'github' => GithubProvider::class,
        'yandex' => YandexProvider::class,
        'vk'     => VkProvider::class,
    ];

    public function __construct(private readonly MailService $mail)
    {
    }

    /**
     * Redirect to provider OAuth page
     */
    public function redirect(string $provider, Request $request): RedirectResponse
    {
        $oauthProvider = $this->resolveEnabledProvider($provider);

        return $this->redirectToProvider($oauthProvider, $request);
    }

    /**
     * Handle provider callback
     */
    public function callback(string $provider, Request $request): RedirectResponse
    {
        if ($request->input('error')) {
            return redirect('login')->with('danger', __('social_auth::social_auth.access_denied'));
        }

        $oauthProvider = $this->resolveEnabledProvider($provider);

        // CSRF state check
        $state = $request->input('state');
        $sessionState = $request->session()->pull('oauth_state');

        if (! $state || $state !== $sessionState) {
            return redirect('login')->with('danger', __('social_auth::social_auth.invalid_state'));
        }

        $code = $request->input('code');
        if (! $code) {
            return redirect('login')->with('danger', __('social_auth::social_auth.no_code'));
        }

        try {
            if ($oauthProvider instanceof VkProvider) {
                $codeVerifier = $request->session()->pull('oauth_code_verifier', '');
                $deviceId = $request->input('device_id', '');
                $tokenData = $oauthProvider->getTokenData($code, $codeVerifier, $deviceId);
                $token = $tokenData['access_token'];
                $oauthUser = $oauthProvider->getUser($token);
            } else {
                $token = $oauthProvider->getToken($code);
                $oauthUser = $oauthProvider->getUser($token);
            }
        } catch (ConnectionException|RuntimeException $e) {
            report($e);

            $fallback = Auth::check() ? redirect()->route('social.accounts') : redirect('login');

            return $fallback->with('danger', __('social_auth::social_auth.provider_error'));
        }

        $providerId = $oauthUser['id'];

        // Текущий пользователь хочет привязать аккаунт
        $current = Auth::user();

        if ($current) {
            return $this->linkAccount($current, $provider, $providerId, $token);
        }

        // Ищем существующую привязку
        $social = Social::query()
            ->where('provider', $provider)
            ->where('provider_id', $providerId)
            ->first();

        if ($social) {
            $user = $social->user;

            if (! $user || $user->level === User::BANNED) {
                return redirect('login')->with('danger', __('social_auth::social_auth.account_banned'));
            }

            // Токен не трогаем: после смены APP_KEY прежний не расшифровать, и вход падал бы
            $social->update(['last_login_at' => now()]);

            Auth::login($user, true);
            $request->session()->regenerate();

            return redirect()->intended('/')
                ->with('success', __('users.welcome', ['login' => $user->getName()], $user->language));
        }

        // Новый пользователь — регистрируем
        return $this->registerUser($provider, $providerId, $token, $oauthUser, $request);
    }

    /**
     * Привязка соцсети к текущему аккаунту
     */
    public function link(string $provider, Request $request): RedirectResponse
    {
        $oauthProvider = $this->resolveProvider($provider);

        if (! $oauthProvider) {
            abort(404);
        }

        if (! setting('social_' . $provider . '_enabled')) {
            return redirect()->route('social.accounts')
                ->with('danger', __('social_auth::social_auth.provider_disabled'));
        }

        return $this->redirectToProvider($oauthProvider, $request);
    }

    /**
     * Отвязка соцсети от аккаунта
     */
    public function unlink(string $provider): RedirectResponse
    {
        Social::query()
            ->where('user_id', auth()->id())
            ->where('provider', $provider)
            ->delete();

        return redirect()->route('social.accounts')
            ->with('success', __('social_auth::social_auth.unlinked'));
    }

    /**
     * Страница управления привязанными аккаунтами
     */
    public function accounts(#[CurrentUser] User $user): View
    {
        $socials = Social::query()
            ->where('user_id', $user->id)
            ->pluck('provider_id', 'provider');

        $availableProviders = array_filter(
            array_keys($this->providers),
            fn ($p) => (bool) setting('social_' . $p . '_enabled')
        );

        return view('social_auth::accounts', compact('socials', 'availableProviders', 'user'));
    }

    /**
     * Форма ввода email (когда провайдер не вернул email)
     */
    public function completeForm(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('social_pending')) {
            return redirect('login');
        }

        return view('social_auth::complete');
    }

    /**
     * Завершение регистрации — сохраняем email введённый вручную
     */
    public function complete(CompleteRequest $request): RedirectResponse
    {
        $pending = $request->session()->pull('social_pending');

        if (! $pending) {
            return redirect('login');
        }

        $email = Str::lower($request->validated('email'));

        if (! setting('openreg')) {
            return redirect('login')->with('danger', __('users.registration_suspended'));
        }

        return $this->createUserWithSocial(
            $email,
            $pending['name'] ?? '',
            $pending['provider'],
            $pending['provider_id'],
            $pending['token'],
            $request,
            false
        );
    }

    private function linkAccount(User $user, string $provider, string $providerId, string $token): RedirectResponse
    {
        $existing = Social::query()
            ->where('provider', $provider)
            ->where('provider_id', $providerId)
            ->first();

        if ($existing && $existing->user_id !== $user->id) {
            return redirect()->route('social.accounts')
                ->with('danger', __('social_auth::social_auth.already_linked_other'));
        }

        Social::query()->updateOrCreate(
            ['provider' => $provider, 'user_id' => $user->id],
            ['provider_id' => $providerId, 'last_login_at' => now()]
        );

        return redirect()->route('social.accounts')
            ->with('success', __('social_auth::social_auth.linked'));
    }

    private function registerUser(string $provider, string $providerId, string $token, array $oauthUser, Request $request): RedirectResponse
    {
        if (! setting('openreg')) {
            return redirect('login')->with('danger', __('users.registration_suspended'));
        }

        $email = $this->providerEmail($oauthUser['email'] ?? null);

        // Проверка занятости email
        if ($email) {
            if (BlackList::isBlacklisted('email', $email)) {
                return redirect('login')->with('danger', __('users.email_is_blacklisted'));
            }

            if (BlackList::isBlacklisted('domain', Str::afterLast($email, '@'))) {
                return redirect('login')->with('danger', __('users.domain_is_blacklisted'));
            }

            // Адрес подтвердили и провайдер, и сайт — пускаем в существующий аккаунт, а не плодим второй
            $existing = User::query()->where('email', $email)->first();

            // Без подтверждения почты адрес мог вписать кто угодно: чужую заготовку с известным
            // ему паролем заняли бы вместе. Такой аккаунт привязывается изнутри, после входа
            if ($existing && (! UserService::isEmailConfirm() || $existing->isPended())) {
                return redirect('login')->with('danger', __('social_auth::social_auth.email_exists'));
            }

            if ($existing) {
                return $this->attachAndLogin($existing, $provider, $providerId, $token, $request);
            }
        }

        // Email не получен от провайдера — просим ввести вручную
        if (! $email) {
            $request->session()->put('social_pending', [
                'provider'    => $provider,
                'provider_id' => $providerId,
                'token'       => $token,
                'name'        => $oauthUser['name'] ?? '',
            ]);

            return redirect()->route('social.complete');
        }

        return $this->createUserWithSocial(
            $email,
            $oauthUser['name'] ?? '',
            $provider,
            $providerId,
            $token,
            $request
        );
    }

    /**
     * Email провайдера проходит те же правила, что и введённый руками: адрес, который
     * ядро не пропустит при регистрации (кириллица в имени или домене), считается
     * неполученным — пользователь вводит свой на форме завершения регистрации
     */
    private function providerEmail(?string $email): ?string
    {
        if (blank($email)) {
            return null;
        }

        $email = Str::lower($email);

        return Validator::make(['email' => $email], ['email' => [new EmailRule()]])->passes() ? $email : null;
    }

    /**
     * Привязывает соцсеть к существующему пользователю и логинит его
     */
    private function attachAndLogin(User $user, string $provider, string $providerId, string $token, Request $request): RedirectResponse
    {
        if ($user->level === User::BANNED) {
            return redirect('login')->with('danger', __('social_auth::social_auth.account_banned'));
        }

        Social::query()->create([
            'user_id'       => $user->id,
            'provider'      => $provider,
            'provider_id'   => $providerId,
            'token'         => $token,
            'last_login_at' => now(),
        ]);

        Auth::login($user, true);
        $request->session()->regenerate();

        return redirect()->intended('/')
            ->with('success', __('users.welcome', ['login' => $user->getName()], $user->language));
    }

    /**
     * Заводит аккаунт и привязывает к нему соцсеть
     *
     * $emailVerified говорит, чей это адрес: подтверждённый провайдером или введённый
     * руками. Во втором случае сайт с обязательным подтверждением обязан прислать письмо —
     * иначе через соцсеть заводился бы аккаунт на чужой ящик в обход общего правила
     */
    private function createUserWithSocial(
        string $email,
        string $name,
        string $provider,
        string $providerId,
        string $token,
        Request $request,
        bool $emailVerified = true,
    ): RedirectResponse {
        $login = $this->generateLogin($name);
        $needsConfirm = ! $emailVerified && UserService::isEmailConfirm();
        $confirmToken = $needsConfirm ? Str::random(32) : null;

        $user = User::query()->create([
            'login'         => $login,
            'password'      => Hash::make(Str::random(32)),
            'email'         => $email,
            'level'         => $needsConfirm ? User::PENDED : User::USER,
            'themes'        => setting('themes'),
            'point'         => 0,
            'language'      => setting('language'),
            'money'         => setting('registermoney'),
            'subscribe'     => Str::random(32),
            'confirm_token' => $confirmToken,
            'updated_at'    => now(),
        ]);

        Social::query()->create([
            'user_id'       => $user->id,
            'provider'      => $provider,
            'provider_id'   => $providerId,
            'token'         => $token,
            'last_login_at' => now(),
        ]);

        $textNotice = textNotice('register', ['username' => $login]);
        $user->sendMessage(null, $textNotice);

        // Аккаунт заводится мимо UserService::register(), хуки модулей зовутся здесь
        foreach (Registry::$onRegisterSave as $handler) {
            $handler($user, $request);
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        if ($needsConfirm) {
            // Пароля у аккаунта нет, вход только через провайдера — в письме звёздочки,
            // как это делает повторная отправка в ядре
            $this->mail->queue('mailer.register', [
                'to'         => $email,
                'subject'    => 'Регистрация на ' . setting('title'),
                'login'      => $login,
                'password'   => '*****',
                'confirmUrl' => $this->confirmUrl((string) $confirmToken),
            ]);

            // CheckUserState сам удержит аккаунт на странице подтверждения
            return redirect()->route('verify')
                ->with('success', __('users.confirm_code_success_sent'));
        }

        return redirect('/')
            ->with('success', __('users.welcome', ['login' => $login], $user->language));
    }

    /**
     * Ссылка подтверждения для письма, правила те же, что в UserService ядра
     *
     * Домен из APP_URL: route() взял бы его из заголовка Host, а он приходит от клиента.
     * APP_URL=http://localhost значит, что адрес не задан, — тогда остаётся домен запроса
     */
    private function confirmUrl(string $token): string
    {
        if (in_array(parse_url((string) config('app.url'), PHP_URL_HOST), ['localhost', '127.0.0.1', null, false], true)) {
            return route('confirm', ['token' => $token]);
        }

        return rtrim((string) config('app.url'), '/') . route('confirm', ['token' => $token], false);
    }

    private function redirectToProvider(AbstractOAuthProvider $oauthProvider, Request $request): RedirectResponse
    {
        $state = Str::random(40);
        $request->session()->put('oauth_state', $state);

        if ($oauthProvider instanceof VkProvider) {
            $pkce = $oauthProvider->buildAuthUrlWithPkce($state);
            $request->session()->put('oauth_code_verifier', $pkce['code_verifier']);

            return redirect($pkce['url']);
        }

        return redirect($oauthProvider->buildAuthUrl($state));
    }

    private function generateLogin(string $name): string
    {
        $login = Str::ascii(mb_strtolower(trim($name)));
        $login = preg_replace('/[^a-z0-9\-]/', '-', $login) ?? '';
        $login = preg_replace('/-+/', '-', $login) ?? '';
        $login = trim($login, '-');
        $login = Str::substr($login, 0, 20);

        if (strlen($login) < 3) {
            $login = 'user';
        }

        $base = $login;
        $i = 0;

        // login = varchar(20): база подрезается под длину суффикса, чтобы сумма не превысила 20.
        // Блэклист-логин не блокирует регистрацию (логин автогенерится) — просто перегенерируется
        while (
            User::query()->where('login', $login)->exists()
            || BlackList::isBlacklisted('login', $login)
        ) {
            $i++;
            $suffix = (string) $i;
            $login = Str::substr($base, 0, 20 - strlen($suffix)) . $suffix;
        }

        return $login;
    }

    private function resolveProvider(string $name): ?AbstractOAuthProvider
    {
        $class = $this->providers[$name] ?? null;

        return $class ? new $class() : null;
    }

    /**
     * Возвращает включённый провайдер либо обрывает запрос (404/403)
     */
    private function resolveEnabledProvider(string $provider): AbstractOAuthProvider
    {
        $oauthProvider = $this->resolveProvider($provider);

        if (! $oauthProvider) {
            abort(404);
        }

        if (! setting('social_' . $provider . '_enabled')) {
            abort(403, __('social_auth::social_auth.provider_disabled'));
        }

        return $oauthProvider;
    }
}
