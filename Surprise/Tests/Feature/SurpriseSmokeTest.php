<?php

namespace Modules\Surprise\Tests\Feature;

use App\Models\Comment;
use App\Models\Message;
use App\Models\Poll;
use App\Models\User;
use App\Support\Registry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\Forum\Models\Post;
use Modules\Forum\Models\Topic;
use Modules\Surprise\Models\Surprise;
use Modules\Surprise\Services\YearSummary;
use Modules\Surprise\Support\Season;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\ModuleTestCase;

class SurpriseSmokeTest extends ModuleTestCase
{
    protected string $moduleName = 'Surprise';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        // Подарок выдаётся только в новогодние дни
        CarbonImmutable::setTestNow('2027-01-01 12:00:00');

        $this->overrideSetting('bonusmoney', 0);
        $this->overrideSetting('surprise_from', '25.12');
        $this->overrideSetting('surprise_to', '05.01');

        Surprise::query()->delete();
        Cache::flush();

        $this->user = User::factory()->create(['money' => 0, 'point' => 100, 'posrating' => 0]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function testOpeningPageDoesNotGiveGift(): void
    {
        $this->actingAs($this->user)->get('/surprise')->assertOk()->assertSee(__('surprise::surprise.take'));
        $this->assertDatabaseCount('surprise', 0);

        $this->post('/surprise')->assertRedirect(route('surprise'));
        $this->get('/surprise')->assertOk()
            ->assertSee(__('surprise::surprise.gift_received'))
            ->assertDontSee(__('surprise::surprise.take'));
    }

    public function testHeaderIconShakesUntilGiftIsReceived(): void
    {
        // Подарок прошлого года не считается
        Surprise::factory()->create(['user_id' => $this->user->id, 'year' => 2026]);

        $this->actingAs($this->user)->get('/surprise')->assertOk()
            ->assertSee('fa-gift fa-lg fa-shake"', false)
            ->assertDontSee('fa-gift fa-lg text-danger', false);

        $this->post('/surprise')->assertRedirect(route('surprise'));
        $this->get('/surprise')->assertOk()
            ->assertSee('fa-gift fa-lg"', false)
            ->assertDontSee('fa-shake');
    }

    public function testPageIsClosedOutOfSeasonExceptForBoss(): void
    {
        CarbonImmutable::setTestNow('2026-12-24 23:59:59');
        $this->actingAs($this->user)->get('/surprise')->assertForbidden();

        $boss = User::factory()->create(['level' => User::BOSS]);
        $this->actingAs($boss)->get('/surprise')->assertOk()
            ->assertSee(__('surprise::surprise.preview', ['date' => '25.12']))
            ->assertDontSee(__('surprise::surprise.take'));
        $this->post('/surprise')->assertForbidden();

        CarbonImmutable::setTestNow('2026-12-25 00:00:01');
        $this->actingAs($this->user)->get('/surprise')->assertOk()->assertSee(__('surprise::surprise.summary_title', ['year' => 2026]));
    }

    public function testGiftIsShownOnPageAndInMessage(): void
    {
        $this->user->update(['point' => 500, 'money' => 0, 'posrating' => 0]);
        $page = $this->actingAs($this->user)->followingRedirects()->post('/surprise')->assertOk();
        $user = $this->user->refresh();
        $gift = [
            plural($user->money, setting('moneyname')),
            plural($user->point - 500, setting('scorename')),
        ];
        $rating = __('surprise::surprise.gift_rating', ['rating' => $user->posrating]);

        $page->assertSeeInOrder([...$gift, $rating]);

        $text = (string) Message::query()->latest('id')->firstOrFail()->getRawOriginal('text');
        $this->assertStringContainsString($gift[0], $text);
        $this->assertStringContainsString($gift[1], $text);
        $this->assertStringContainsString('2027', $text);

        $this->get('/surprise')->assertOk()
            ->assertSeeInOrder([...$gift, $rating]);

        // Подарок выдан до появления поля: сумм нет, страница открывается
        Surprise::query()->update(['gift' => null]);
        $this->get('/surprise')->assertOk()
            ->assertSee(__('surprise::surprise.gift_received'))
            ->assertDontSee($rating);
    }

    public function testNewcomerDoesNotSeeZeroPoints(): void
    {
        $this->user->update(['point' => 0]);

        $this->actingAs($this->user)->followingRedirects()->post('/surprise')->assertOk()
            ->assertDontSee(plural(0, setting('scorename')));
    }

    public function testSummaryCountsOnlyOwnRecordsOfYear(): void
    {
        Relation::morphMap([Topic::$morphName => Topic::class, Post::$morphName => Post::class]);
        Route::get('/topics/{id}', static fn () => '')->name('topics.topic');
        Route::getRoutes()->refreshNameLookups();
        Registry::ratingType(Post::$morphName);

        // Сдвиг из профиля: у сайта ещё 31 декабря, у пользователя уже 1 января
        $this->user->update(['timezone' => 3]);
        $topic = Topic::factory()->create(['title' => 'Лучшая тема', 'user_id' => $this->user->id, 'created_at' => '2026-03-01 21:30:00']);
        $post = fn (string $date, array $data = []) => Post::factory()->create($data + ['topic_id' => $topic->id, 'user_id' => $this->user->id, 'created_at' => $date]);

        $post('2025-12-31 22:00:00');
        $post('2025-12-31 20:00:00');
        $post('2026-12-31 22:00:00');
        $best = $post('2026-05-05 10:00:00', ['rating' => 7]);
        $post('2025-05-05 10:00:00', ['rating' => 50]);
        $post('2026-05-05 10:00:00', ['user_id' => User::factory(), 'rating' => 90]);

        // 21:30 на сайте — половина первого ночи у пользователя
        for ($i = 0; $i < 9; $i++) {
            $post('2026-03-01 21:30:00');
        }

        foreach (['+' => '2026-06-01', '-' => '2026-06-02'] as $vote => $date) {
            Poll::query()->create(['relate_type' => Post::$morphName, 'relate_id' => $best->id, 'user_id' => User::factory()->create()->id, 'vote' => $vote, 'created_at' => $date]);
        }

        $summary = app(YearSummary::class)->get($this->user, 2026);

        $this->assertSame(['posts' => 11, 'topics' => 1], $summary['counts']);
        $this->assertSame(11, $summary['total']);
        $this->assertSame(3, $summary['days']);
        $this->assertSame(3, $summary['month']);
        $this->assertSame('night', $summary['daytime']);
        $this->assertSame(1, $summary['likes']);
        $this->assertSame('posts', $summary['rank']);
        $this->assertSame(['title' => 'Лучшая тема', 'url' => '/topics/' . $topic->id . '?pid=' . $best->id, 'rating' => 7], $summary['best']);
        $this->assertNull($summary['place']);

        $this->actingAs($this->user)->get('/surprise')->assertOk()->assertSee('Лучшая тема')->assertSee(__('surprise::surprise.daytimes.night'));
    }

    public function testGiftsAreCountedOnlyWhenModuleIsEnabled(): void
    {
        $friend = User::factory()->create();
        $gift = fn (int $to, int $from, string $date) => DB::table('gifts_users')->insert(['gift_id' => 1, 'user_id' => $to, 'send_user_id' => $from, 'text' => '', 'created_at' => $date, 'deleted_at' => $date]);
        $gift($this->user->id, $friend->id, '2026-05-05');
        $gift($this->user->id, $friend->id, '2025-05-05');
        $gift($friend->id, $this->user->id, '2026-05-05');
        $gift($friend->id, $this->user->id, '2026-05-06');

        $this->assertSame(0, app(YearSummary::class)->get($this->user, 2026)['gifts_sent']);

        Cache::flush();
        Cache::put('modules', ['version' => ROTOR_VERSION, 'modules' => ['Gift' => []]]);
        $summary = app(YearSummary::class)->get($this->user, 2026);

        $this->assertSame([1, 2], [$summary['gifts_received'], $summary['gifts_sent']]);
    }

    public function testPostWithoutTopicDoesNotBreakPage(): void
    {
        Relation::morphMap([Topic::$morphName => Topic::class, Post::$morphName => Post::class]);
        Route::get('/topics/{id}', static fn () => '')->name('topics.topic');
        Route::getRoutes()->refreshNameLookups();

        $post = Post::factory()->create(['user_id' => $this->user->id, 'rating' => 5, 'created_at' => '2026-05-05 10:00:00']);
        Topic::query()->whereKey($post->topic_id)->toBase()->delete();

        $this->actingAs($this->user)->get('/surprise')->assertOk()->assertDontSee(__('surprise::surprise.best'));
        $this->assertNull(app(YearSummary::class)->get($this->user, 2026)['best']);
    }

    public function testPlaceAmongAuthors(): void
    {
        $comments = static fn (int $userId, int $count) => Comment::factory()->count($count)->create(['user_id' => $userId, 'created_at' => '2026-05-05 10:00:00']);

        for ($i = 0; $i < 10; $i++) {
            $comments(User::factory()->create()->id, $i < 8 ? 1 : 3);
        }
        $comments($this->user->id, 2);

        $this->assertSame(80, app(YearSummary::class)->get($this->user, 2026)['place']);
    }

    public function testGiftIsGiven(): void
    {
        $this->actingAs($this->user)->post('/surprise')->assertRedirect();

        $user = $this->user->fresh();

        $this->assertGreaterThanOrEqual(10000, $user->money);
        $this->assertGreaterThan(100, $user->point);
        $this->assertGreaterThan(0, $user->posrating);
        $this->assertSame($user->posrating, $user->rating);

        $this->assertDatabaseHas('surprise', ['user_id' => $this->user->id, 'year' => '2027']);

        // О подарке сообщают в приват
        $this->assertSame(1, $user->getCountMessages());
    }

    public function testGiftIsGivenOnceAYear(): void
    {
        $this->actingAs($this->user)->post('/surprise');

        $money = $this->user->fresh()->money;

        $this->actingAs($this->user)
            ->post('/surprise')
            ->assertSee(__('surprise::surprise.already_received'));

        $this->assertSame($money, $this->user->fresh()->money);
        $this->assertDatabaseCount('surprise', 1);
    }

    public function testNewcomerGetsNoPoints(): void
    {
        $this->user->update(['point' => 10]);

        $this->actingAs($this->user)->post('/surprise')->assertRedirect();

        // Баллы дают только тем, у кого их уже больше 50
        $this->assertSame(10, $this->user->fresh()->point);
    }

    public function testGiftIsClosedAfterHolidays(): void
    {
        CarbonImmutable::setTestNow('2027-02-01 12:00:00');

        $this->actingAs($this->user)
            ->post('/surprise')
            ->assertSee(__('surprise::surprise.date_receipt'));

        $this->assertDatabaseCount('surprise', 0);
    }

    public function testGuestIsRejected(): void
    {
        $this->get('/surprise')->assertForbidden();
        $this->post('/surprise')->assertForbidden();

        $this->assertDatabaseCount('surprise', 0);
    }

    #[DataProvider('seasonProvider')]
    public function testSeason(string $now, string $from, string $to, bool $isOpen, int $year): void
    {
        CarbonImmutable::setTestNow($now);
        $this->overrideSetting('surprise_from', $from);
        $this->overrideSetting('surprise_to', $to);

        $this->assertSame([$isOpen, $year], [Season::isOpen(), Season::year()]);
    }

    public static function seasonProvider(): array
    {
        return [
            'накануне'          => ['2026-12-24 23:59:59', '25.12', '05.01', false, 2027],
            'первый день'       => ['2026-12-25 00:00:00', '25.12', '05.01', true, 2027],
            'после полуночи'    => ['2027-01-01 00:00:00', '25.12', '05.01', true, 2027],
            'последний день'    => ['2027-01-05 23:59:59', '25.12', '05.01', true, 2027],
            'закончился'        => ['2027-01-06 00:00:00', '25.12', '05.01', false, 2027],
            'весь декабрь'      => ['2026-12-01 12:00:00', '01.12', '31.12', true, 2027],
            'только январь'     => ['2026-12-31 12:00:00', '01.01', '10.01', false, 2027],
            'даты не заполнены' => ['2026-12-26 12:00:00', '', '', false, 2027],
        ];
    }

    public function testGiftIsGivenOnceForWholeSeason(): void
    {
        CarbonImmutable::setTestNow('2026-12-26 12:00:00');
        $this->actingAs($this->user)->followingRedirects()->post('/surprise')->assertOk()
            ->assertSee(__('surprise::surprise.greeting_before', ['year' => 2027]));

        $text = (string) Message::query()->latest('id')->firstOrFail()->getRawOriginal('text');
        $this->assertStringContainsString(__('surprise::surprise.greeting_before', ['year' => 2027]), $text);

        CarbonImmutable::setTestNow('2027-01-02 12:00:00');
        $this->overrideSetting('surprise_to', '10.01');
        $this->post('/surprise')->assertForbidden();
        $this->get('/surprise')->assertOk()->assertSee(__('surprise::surprise.greeting', ['year' => 2027]));

        $this->assertDatabaseCount('surprise', 1);
    }

    public function testBossSavesSettings(): void
    {
        $this->actingAs(User::factory()->create(['level' => User::BOSS]));

        $this->get('/admin/surprise-settings')->assertOk()->assertSee('sets[surprise_from]');

        $this->post('/admin/surprise-settings', ['sets' => ['surprise_from' => '31.02', 'surprise_to' => '05.01']])
            ->assertSessionHasErrors('sets.surprise_from');

        $this->post('/admin/surprise-settings', ['sets' => ['surprise_from' => '20.12', 'surprise_to' => '07.01']])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('settings', ['name' => 'surprise_from', 'value' => '20.12']);
        $this->assertDatabaseHas('settings', ['name' => 'surprise_to', 'value' => '07.01']);
    }

    public function testAdminCannotOpenSettings(): void
    {
        $this->actingAs(User::factory()->create(['level' => User::ADMIN]));

        $this->get('/admin/surprise-settings')->assertForbidden();
    }
}
