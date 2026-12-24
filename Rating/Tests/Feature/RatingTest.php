<?php

namespace Modules\Rating\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Rating\Models\Rating;
use Modules\Rating\Services\RatingService;
use Tests\ModuleTestCase;

class RatingTest extends ModuleTestCase
{
    protected string $moduleName = 'Rating';

    private User $user;

    private User $recipient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->overrideSetting('editratingpoint', 10);
        $this->overrideSetting('ratinglist', 10);

        $this->user = User::factory()->create(['point' => 100, 'rating' => 5, 'posrating' => 5]);
        $this->recipient = User::factory()->create(['rating' => 0, 'posrating' => 0, 'negrating' => 0]);
    }

    public function testPlusRaisesReputation(): void
    {
        $this->actingAs($this->user)
            ->post('/users/' . $this->recipient->login . '/rating?vote=plus', ['text' => 'Хороший человек'])
            ->assertRedirect('users/' . $this->recipient->login);

        $recipient = $this->recipient->fresh();

        $this->assertSame(1, $recipient->posrating);
        $this->assertSame(1, $recipient->rating);
        $this->assertDatabaseHas('rating', [
            'user_id'      => $this->user->id,
            'recipient_id' => $this->recipient->id,
            'vote'         => '+',
        ]);

        // Получатель узнаёт об оценке из привата
        $this->assertSame(1, $recipient->getCountMessages());
    }

    public function testMinusLowersReputation(): void
    {
        $this->actingAs($this->user)
            ->post('/users/' . $this->recipient->login . '/rating?vote=minus', ['text' => 'Нарушает правила'])
            ->assertRedirect('users/' . $this->recipient->login);

        $recipient = $this->recipient->fresh();

        $this->assertSame(1, $recipient->negrating);
        $this->assertSame(-1, $recipient->rating);
    }

    public function testMinusNeedsOwnReputation(): void
    {
        $this->user->update(['rating' => 0]);

        $this->actingAs($this->user)
            ->post('/users/' . $this->recipient->login . '/rating?vote=minus', ['text' => 'Нарушает правила'])
            ->assertSessionHasErrors('vote');

        $this->assertDatabaseCount('rating', 0);
    }

    public function testUnknownVoteIsRejected(): void
    {
        // Раньше любое значение, кроме plus, шло минусом в обход проверки своей репутации
        $this->user->update(['rating' => 0]);

        $this->actingAs($this->user)
            ->post('/users/' . $this->recipient->login . '/rating?vote=down', ['text' => 'Нарушает правила'])
            ->assertSessionHasErrors('vote');

        $this->assertDatabaseCount('rating', 0);
        $this->assertSame(0, $this->recipient->fresh()->negrating);
    }

    public function testShortTextIsRejected(): void
    {
        $this->actingAs($this->user)
            ->post('/users/' . $this->recipient->login . '/rating?vote=plus', ['text' => 'Ок'])
            ->assertSessionHasErrors('text');

        $this->assertDatabaseCount('rating', 0);
    }

    public function testMarkupIsNotCountedInLength(): void
    {
        $this->actingAs($this->user)
            ->post('/users/' . $this->recipient->login . '/rating?vote=plus', ['text' => '<p><b>Ок</b></p>'])
            ->assertSessionHasErrors('text');

        $this->assertDatabaseCount('rating', 0);
    }

    public function testFormOpens(): void
    {
        $this->actingAs($this->user)
            ->get('/users/' . $this->recipient->login . '/rating?vote=minus')
            ->assertOk()
            ->assertSee('value="minus" selected', false);
    }

    public function testFormIsClosedWhenVoteIsBlocked(): void
    {
        $this->vote();

        $this->actingAs($this->user)
            ->get('/users/' . $this->recipient->login . '/rating?vote=plus')
            ->assertSee(__('rating::ratings.reputation_already_changed'));
    }

    public function testVoteNeedsPoints(): void
    {
        $this->user->update(['point' => 1]);

        $this->actingAs($this->user)
            ->post('/users/' . $this->recipient->login . '/rating?vote=plus', ['text' => 'Хороший человек'])
            ->assertSee(__('rating::ratings.reputation_point', ['point' => plural(10, setting('scorename'))]));

        $this->assertDatabaseCount('rating', 0);
    }

    public function testSecondVoteIsBlockedForHalfYear(): void
    {
        $this->vote(['created_at' => now()->subMonths(5)]);

        $this->actingAs($this->user)
            ->post('/users/' . $this->recipient->login . '/rating?vote=plus', ['text' => 'И ещё раз'])
            ->assertSee(__('rating::ratings.reputation_already_changed'));

        $this->assertDatabaseCount('rating', 1);
    }

    public function testRepeatVoteThroughFormIsBlocked(): void
    {
        $url = '/users/' . $this->recipient->login . '/rating?vote=plus';

        $this->actingAs($this->user)->post($url, ['text' => 'Первый голос'])->assertRedirect();

        $this->travel(10)->minutes();

        $this->actingAs($this->user)->post($url, ['text' => 'Второй голос'])
            ->assertSee(__('rating::ratings.reputation_already_changed'));

        $this->assertDatabaseCount('rating', 1);
    }

    public function testVoteIsAllowedAgainAfterHalfYear(): void
    {
        $this->vote(['created_at' => now()->subMonths(7)]);

        $this->actingAs($this->user)
            ->post('/users/' . $this->recipient->login . '/rating?vote=plus', ['text' => 'Прошло много времени'])
            ->assertRedirect('users/' . $this->recipient->login);

        $this->assertDatabaseCount('rating', 2);
    }

    public function testVoteForYourselfIsRejected(): void
    {
        $this->actingAs($this->user)
            ->post('/users/' . $this->user->login . '/rating?vote=plus', ['text' => 'Сам себе хорош'])
            ->assertSee(__('rating::ratings.reputation_yourself'));

        $this->assertDatabaseCount('rating', 0);
    }

    public function testUnknownUserIsNotFound(): void
    {
        $this->actingAs($this->user)
            ->get('/users/nobody/rating?vote=plus')
            ->assertNotFound();
    }

    public function testGuestIsRejected(): void
    {
        $this->get('/users/' . $this->recipient->login . '/rating?vote=plus')
            ->assertForbidden();
    }

    public function testHistoryPagesAreOpen(): void
    {
        $this->vote();

        $this->actingAs($this->user)
            ->get('/ratings/' . $this->recipient->login)
            ->assertOk()
            ->assertSee('Хороший человек');

        $this->actingAs($this->user)
            ->get('/ratings/' . $this->user->login . '/gave')
            ->assertOk()
            ->assertSee('Хороший человек');
    }

    public function testOnlyAdminDeletesRecord(): void
    {
        $rating = $this->vote();

        $this->actingAs($this->user)
            ->postJson('/ratings/delete', ['id' => $rating->id], $this->ajax())
            ->assertForbidden()
            ->assertJsonPath('success', false);

        $admin = User::factory()->create(['level' => User::ADMIN]);

        $this->actingAs($admin)
            ->postJson('/ratings/delete', ['id' => $rating->id], $this->ajax())
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseCount('rating', 0);
    }

    public function testVotesAreRemovedWithUser(): void
    {
        $this->vote();

        // Голоса чистит хук onDeleteUser
        $this->recipient->delete();

        $this->assertDatabaseCount('rating', 0);
    }

    public function testDeletedVoteReturnsReputation(): void
    {
        $this->recipient->update(['posrating' => 3, 'negrating' => 1, 'rating' => 2]);
        $admin = User::factory()->create(['level' => User::ADMIN]);

        $plus = $this->vote();
        $minus = $this->vote(['vote' => '-']);

        $this->actingAs($admin)->postJson('/ratings/delete', ['id' => $plus->id], $this->ajax())->assertOk();
        $this->assertReputation(2, 1);

        // Повторное удаление ничего не вычитает
        $this->postJson('/ratings/delete', ['id' => $plus->id], $this->ajax())->assertOk();
        $this->assertReputation(2, 1);

        $this->postJson('/ratings/delete', ['id' => $minus->id], $this->ajax())->assertOk();
        $this->assertReputation(2, 0);
    }

    public function testVotesOfDeletedUserLeaveReputation(): void
    {
        $this->recipient->update(['posrating' => 3, 'negrating' => 0, 'rating' => 3]);
        $this->vote();
        $this->vote(['created_at' => now()->subYear()]);
        $foreign = $this->vote(['user_id' => User::factory()->create()->id]);

        $this->user->delete();

        $this->assertReputation(1, 0);
        $this->assertModelExists($foreign);
        $this->assertDatabaseCount('rating', 1);
    }

    public function testParallelDeleteSubtractsVoteOnce(): void
    {
        $this->recipient->update(['posrating' => 3, 'negrating' => 0, 'rating' => 3]);
        $rating = $this->vote();

        // Соседний запрос удаляет голос, когда этот его уже прочитал
        Rating::retrieved(static function (Rating $model): void {
            DB::table('rating')->where('id', $model->id)->delete();
        });

        app(RatingService::class)->delete($rating->id);

        $this->assertReputation(3, 0);
    }

    private function assertReputation(int $plus, int $minus): void
    {
        $recipient = $this->recipient->fresh();

        $this->assertSame([$plus, $minus, $plus - $minus], [$recipient->posrating, $recipient->negrating, $recipient->rating]);
    }

    /**
     * Удаление идёт только запросом из браузера
     */
    private function ajax(): array
    {
        return ['X-Requested-With' => 'XMLHttpRequest'];
    }

    private function vote(array $attributes = []): Rating
    {
        return Rating::factory()->create([
            'user_id'      => $this->user->id,
            'recipient_id' => $this->recipient->id,
            'text'         => 'Хороший человек',
            'vote'         => '+',
            ...$attributes,
        ]);
    }

    public function testVotesInRowAreFlood(): void
    {
        // Комментарий к голосу уходит личным сообщением: без паузы это была рассылка
        $this->overrideSetting('floodstime', 30);
        $other = User::factory()->create();

        $this->actingAs($this->user)
            ->post('/users/' . $this->recipient->login . '/rating?vote=plus', ['text' => 'Хороший человек'])
            ->assertSessionHasNoErrors();
        $this->post('/users/' . $other->login . '/rating?vote=plus', ['text' => 'Хороший человек'])
            ->assertSessionHasErrors('text');

        $this->assertSame(0, $other->fresh()->getCountMessages());
    }
}
