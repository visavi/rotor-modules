<?php

namespace Modules\Reaction\Tests\Feature;

use App\Models\Comment;
use App\Models\Message;
use App\Models\User;
use App\Services\FeedService;
use App\Support\Hook;
use App\Support\Registry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Modules\Reaction\Models\Reaction;
use Modules\Reaction\Models\ReactionVote;
use Modules\Reaction\Services\ReactionService;
use Tests\ModuleTestCase;

class ReactionTest extends ModuleTestCase
{
    protected string $moduleName = 'Reaction';

    private User $user;

    private User $author;

    private Comment $comment;

    private Reaction $free;

    private Reaction $paid;

    protected function setUp(): void
    {
        parent::setUp();

        $this->overrideSetting('reaction_author_percent', 50);

        $this->user = User::factory()->create(['money' => 100]);
        $this->author = User::factory()->create(['money' => 0]);
        $this->comment = Comment::factory()->create(['user_id' => $this->author->id]);
        $this->free = Reaction::factory()->create(['emoji' => '🐸']);
        $this->paid = Reaction::factory()->create(['emoji' => '🦄', 'price' => 51]);
    }

    private function react(Reaction $reaction, array $data = []): TestResponse
    {
        return $this->actingAs($this->user)->postJson('/ajax/reaction', $data + [
            'type'     => Comment::$morphName,
            'id'       => $this->comment->id,
            'reaction' => $reaction->id,
            'price'    => $reaction->price,
        ]);
    }

    /**
     * Выводит реакции записей, как шаблон, и возвращает число запросов к таблице
     */
    private function countQueries(int $posts): int
    {
        Comment::factory()->count($posts)->create(['user_id' => $this->author->id]);
        app()->forgetScopedInstances();

        $comments = Comment::query()->latest('id')->limit($posts)->get();
        $count = 0;
        DB::listen(static function ($query) use (&$count): void {
            $count += (int) str_contains($query->sql, 'reaction_votes');
        });

        foreach ($comments as $comment) {
            Hook::call('postEnd', $comment);
        }

        return $count;
    }

    public function testPageReadsReactionsWithOneQuery(): void
    {
        $this->actingAs($this->user);

        $this->assertSame(1, $this->countQueries(1));
        $this->assertSame(1, $this->countQueries(20));
    }

    public function testCachedFeedReadsReactionsWithOneQuery(): void
    {
        $comments = Comment::factory()->count(5)->create(['user_id' => $this->author->id]);
        // Записи из кеша приходят без события загрузки
        $comments = unserialize(serialize($comments));
        app()->forgetScopedInstances();

        $count = 0;
        DB::listen(static function ($query) use (&$count): void {
            $count += (int) str_contains($query->sql, 'reaction_votes');
        });

        (new FeedService())->render($comments);
        $comments->each(static fn (Comment $comment) => Hook::call('postEnd', $comment));

        $this->assertSame(1, $count);
    }

    public function testFreeReactionReplacesPrevious(): void
    {
        $other = Reaction::factory()->create(['emoji' => '🐙']);

        $this->react($this->free)->assertOk()->assertJson(['success' => true]);
        $response = $this->react($other)->assertOk();

        $this->assertStringContainsString('🐙</span> 1', $response->json('html'));
        $this->assertStringNotContainsString('🐸</span> 1', $response->json('html'));
        $this->assertSame([$other->id], ReactionVote::query()->pluck('reaction_id')->all());
        $this->assertSame(100, $this->user->fresh()->money);
    }

    public function testPaidReactionChargesOnceAndSharesWithAuthor(): void
    {
        $this->react($this->free)->assertOk();
        $this->react($this->paid)->assertOk()->assertJsonStructure(['message', 'html']);

        // Повтор не списывает второй раз, бесплатная остаётся рядом
        $this->react($this->paid)->assertStatus(422);

        $this->assertSame(49, $this->user->fresh()->money);
        $this->assertSame(25, $this->author->fresh()->money);
        $this->assertSame(2, ReactionVote::query()->count());
    }

    public function testAuthorIsNotifiedOnlyWhenPaid(): void
    {
        Route::get('/tests/{id}', static fn () => '')->name('tests.view');
        Route::getRoutes()->refreshNameLookups();
        (include base_path('modules/Reaction/database/migrations/2026_12_30_000003_seed_reaction_notice.php'))->up();

        $this->react($this->free)->assertOk();
        $this->assertSame(0, Message::query()->count());

        $this->react($this->paid)->assertOk();
        $message = Message::query()->sole();
        $this->assertSame($this->author->id, $message->user_id);
        $this->assertStringContainsString('@' . $this->user->login, (string) $message->text);
        $this->assertStringContainsString('🦄', (string) $message->text);
        $this->assertStringContainsString('25 ', (string) $message->text);
        $this->assertStringContainsString('#comment_' . $this->comment->id, (string) $message->text);
        $this->assertStringNotContainsString('%', (string) $message->text);

        // Автору ничего не начисляют — и писать не о чем
        $this->overrideSetting('reaction_author_percent', 0);
        $other = Reaction::factory()->create(['price' => 10]);
        $this->react($other)->assertOk();
        $this->assertSame(1, Message::query()->count());
    }

    public function testFreeReactionKeepsPaid(): void
    {
        $this->react($this->paid)->assertOk();
        $this->react($this->free)->assertOk();

        $this->assertSame(2, ReactionVote::query()->count());
    }

    public function testRemoveDoesNotRefund(): void
    {
        $this->react($this->paid)->assertOk();
        $this->react($this->paid, ['remove' => 1])->assertOk();

        $this->assertSame(0, ReactionVote::query()->count());
        $this->assertSame(49, $this->user->fresh()->money);
    }

    public function testNotEnoughMoney(): void
    {
        $this->user->update(['money' => 50]);

        $this->react($this->paid)->assertStatus(422)->assertJson(['success' => false]);

        $this->assertSame(0, ReactionVote::query()->count());
        $this->assertSame(50, $this->user->fresh()->money);
    }

    public function testChangedPriceIsNotCharged(): void
    {
        $this->react($this->paid, ['price' => 10])->assertStatus(422);

        $this->assertSame(100, $this->user->fresh()->money);
    }

    public function testRejectedRequests(): void
    {
        $this->react($this->free, ['type' => ['x']])->assertStatus(422);
        $this->react($this->free, ['id' => 0])->assertStatus(404);
        $this->react($this->free, ['reaction' => 0])->assertStatus(422);

        $this->free->update(['active' => false]);
        $this->react($this->free)->assertStatus(422);

        $this->comment->update(['user_id' => $this->user->id]);
        $this->react($this->paid)->assertStatus(403);

        $this->assertSame(0, ReactionVote::query()->count());
    }

    public function testGuestSeesCountersWithoutButtons(): void
    {
        $this->react($this->free)->assertOk();
        $this->app['auth']->forgetGuards();
        app()->forgetScopedInstances();

        $this->postJson('/ajax/reaction')->assertStatus(403);

        $html = Hook::call('postEnd', $this->comment);

        $this->assertStringContainsString('🐸</span> 1', $html);
        $this->assertStringNotContainsString('data-ajax', $html);
    }

    public function testRareReactionsAreCollapsedExceptOwn(): void
    {
        $reactions = Reaction::query()->orderBy('id')->limit(12)->get();
        $vote = fn (Reaction $reaction, int $userId) => ReactionVote::query()->create([
            'relate_type' => Comment::$morphName,
            'relate_id'   => $this->comment->id,
            'reaction_id' => $reaction->id,
            'user_id'     => $userId,
        ]);

        // Девять видов по одному голосу: прячется одна, ради неё кнопка не нужна
        $reactions->take(9)->each(fn (Reaction $reaction) => $vote($reaction, 1000));
        $this->assertStringNotContainsString('data-bs-toggle="collapse"', Hook::call('postEnd', $this->comment));

        // Двенадцать: последняя своя и видна, под кнопкой остаются три
        $reactions->slice(9, 2)->each(fn (Reaction $reaction) => $vote($reaction, 1000));
        $vote($reactions[11], $this->user->id);
        $this->actingAs($this->user);
        app()->forgetScopedInstances();

        [$visible, $hidden] = explode('class="collapse', Hook::call('postEnd', $this->comment));

        $this->assertStringContainsString(__('reaction::reaction.more', ['count' => 3]), $visible);
        $this->assertStringContainsString($reactions[11]->emoji . '</span> 1', $visible);
        $this->assertSame(3, substr_count($hidden, '</span> 1'));
    }

    public function testNoAddButtonWhenAllReactionsDisabled(): void
    {
        $this->actingAs($this->user);
        $this->assertStringContainsString('data-reaction-open', Hook::call('postEnd', $this->comment));

        Reaction::query()->update(['active' => false]);
        clearCache('reactions');

        $this->assertStringNotContainsString('data-reaction-open', Hook::call('postEnd', $this->comment));
    }

    public function testVotesAreDeletedWithPostAndUser(): void
    {
        $this->react($this->free)->assertOk();
        $this->comment->softDelete();
        $this->assertSame(0, ReactionVote::query()->count());

        $this->comment = Comment::factory()->create(['user_id' => $this->author->id]);
        $this->react($this->free)->assertOk();
        $this->comment->delete();
        $this->assertSame(0, ReactionVote::query()->count());

        $this->comment = Comment::factory()->create(['user_id' => $this->author->id]);
        $this->react($this->free)->assertOk();

        foreach (Registry::$onDeleteUser as $handler) {
            $handler($this->user);
        }

        $this->assertSame(0, ReactionVote::query()->count());
    }

    public function testPaletteOnlyWithReactions(): void
    {
        $this->actingAs($this->user);
        app()->forgetScopedInstances();

        $this->assertStringNotContainsString('reaction-palette', Hook::call('footer'));

        app(ReactionService::class)->for(Comment::$morphName, $this->comment->id);

        $html = Hook::call('footer');
        $this->assertStringContainsString('reaction-palette', $html);

        // На счету 100: реакция за 51 доступна, за 250 погашена
        $this->assertMatchesRegularExpression('/data-price="250"[^>]*\sdisabled/', $html);
        $this->assertDoesNotMatchRegularExpression('/data-price="51"[^>]*\sdisabled/', $html);
    }

    public function testBossManagesReactions(): void
    {
        $this->actingAs($this->user)->get('/admin/reactions')->assertForbidden();

        $this->react($this->free)->assertOk();
        $this->actingAs(User::factory()->create(['level' => User::BOSS]));

        $this->get('/admin/reactions')->assertOk()->assertSee('🐸');
        $this->get('/admin/reaction-settings')->assertOk();
        $this->get('/admin')->assertOk()->assertSee('stat-tile')->assertSee(route('reaction.admin.index'));
        $this->assertSame(1, (Registry::$widgets['reactions']['handler'])(7)['value']);

        $this->post('/admin/reactions', ['emoji' => '🐧', 'price' => 5])->assertSessionHasNoErrors();
        $this->assertContains('🐧', array_column(Reaction::catalog(), 'emoji'));

        $this->put('/admin/reactions', [
            'order' => $this->paid->id . ',' . $this->free->id,
            'items' => [
                $this->free->id => ['emoji' => '🐢', 'price' => 7, 'active' => 0],
                $this->paid->id => ['emoji' => '🦄', 'price' => 51, 'active' => 1],
            ],
        ])->assertSessionHasNoErrors();
        $this->assertSame([1, 2], [$this->paid->fresh()->sort, $this->free->fresh()->sort]);

        $this->put('/admin/reactions', ['order' => ['x'], 'items' => []])->assertSessionHasErrors(['order', 'items']);
        $this->assertSame(
            ['id' => $this->free->id, 'emoji' => '🐢', 'price' => 7, 'active' => false],
            Reaction::catalog()[$this->free->id],
        );

        $this->deleteJson('/admin/reactions/' . $this->free->id)->assertOk();
        $this->assertArrayNotHasKey($this->free->id, Reaction::catalog());
        $this->assertSame(0, ReactionVote::query()->count());
    }
}
