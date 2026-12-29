<?php

namespace Modules\Forum\Tests\Feature;

use App\Models\Feed;
use App\Models\User;
use App\Support\Registry;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;
use Modules\Forum\Models\Forum;
use Modules\Forum\Models\Post;
use Modules\Forum\Models\Topic;
use Tests\ModuleTestCase;

class FeedApiTest extends ModuleTestCase
{
    protected string $moduleName = 'Forum';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Relation::morphMap([
            Topic::$morphName => Topic::class,
            Post::$morphName  => Post::class,
        ]);

        // Ленту регистрирует ModuleServiceProvider, в тестах модуль поднимается вручную
        $config = require base_path('modules/Forum/module.php');
        Registry::feed(Topic::class, $config['models'][Topic::class]['feed']);

        Registry::ratingType(Post::$morphName);

        $this->overrideSetting('feed_topics_show', 1);
        $this->overrideSetting('feed_topics_rating', 0);
        $this->overrideSetting('feed_per_page', 20);
        $this->overrideSetting('feed_cache_time', 0);

        $this->user = User::factory()->create();
    }

    public function testFeedReturnsTopicWithLastPostData(): void
    {
        [$topic, $post] = $this->createTopicInFeed();

        $response = $this->get('/api/feed');

        $response->assertOk();
        $response->assertJsonPath('data.0.type', Topic::$morphName);
        $response->assertJsonPath('data.0.id', $topic->id);
        $response->assertJsonPath('data.0.title', 'Test topic');
        $response->assertJsonPath('data.0.url', route('topics.topic', ['id' => $topic->id]) . '#post_' . $post->id);
        $response->assertJsonPath('data.0.comments_count', 1);
        $response->assertJsonPath('data.0.user.login', $this->user->login);
        $this->assertStringContainsString('Последнее сообщение темы', $response->json('data.0.text'));
    }

    public function testCachedFeedShowsFreshRating(): void
    {
        $this->overrideSetting('feed_cache_time', 300);
        [, $post] = $this->createTopicInFeed();
        $this->get('/api/feed')->assertJsonPath('data.0.rating', 0);

        // Голос меняет рейтинг мимо событий модели, кеш ленты остаётся
        Post::query()->whereKey($post->id)->toBase()->update(['rating' => 3]);

        $this->get('/api/feed')->assertJsonPath('data.0.rating', 3);
    }

    public function testFeedReturnsLastPostTime(): void
    {
        [$topic, $post] = $this->createTopicInFeed();
        $topic->update(['created_at' => now()->subDays(10)]);
        $post->update(['created_at' => now()->subHour()]);

        $response = $this->get('/api/feed');

        $response->assertOk();
        $response->assertJsonPath('data.0.created_at', $post->fresh()->created_at->format('c'));
    }

    public function testFeedReturnsBreadcrumbs(): void
    {
        $parent = Forum::factory()->create(['title' => 'Parent forum']);
        [$topic] = $this->createTopicInFeed();
        $topic->forum->update(['parent_id' => $parent->id]);

        $response = $this->get('/api/feed');

        $response->assertOk();
        $response->assertJsonPath('data.0.breadcrumbs.0.title', __('forum::forums.forums'));
        $response->assertJsonPath('data.0.breadcrumbs.0.url', route('forums.index'));
        $response->assertJsonPath('data.0.breadcrumbs.1.title', 'Parent forum');
        $response->assertJsonPath('data.0.breadcrumbs.2.title', 'Test forum');
        $response->assertJsonPath('data.0.breadcrumbs.2.url', route('forums.forum', ['id' => $topic->forum_id]));
    }

    public function testFeedVoteIsNullForGuest(): void
    {
        [, $post] = $this->createTopicInFeed();

        $response = $this->get('/api/feed');

        $response->assertOk();
        // Цель голосования в теме — последнее сообщение
        $response->assertJsonPath('data.0.vote.type', Post::$morphName);
        $response->assertJsonPath('data.0.vote.id', $post->id);
        $response->assertJsonPath('data.0.vote.value', null);
    }

    public function testFeedReturnsVoteOfCurrentUser(): void
    {
        [, $post] = $this->createTopicInFeed();

        $voter = User::factory()->create(['apikey' => Str::random(32)]);

        $this->postJson('/api/rating', [
            'type' => Post::$morphName,
            'id'   => $post->id,
            'vote' => '+',
        ], ['Authorization' => 'Bearer ' . $voter->apikey])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('rating', 1);

        $this->getJson('/api/feed', ['Authorization' => 'Bearer ' . $voter->apikey])
            ->assertOk()
            ->assertJsonPath('data.0.vote.value', '+')
            ->assertJsonPath('data.0.vote.own', false);
    }

    public function testRatingRequiresToken(): void
    {
        [, $post] = $this->createTopicInFeed();

        $this->postJson('/api/rating', [
            'type' => Post::$morphName,
            'id'   => $post->id,
            'vote' => '+',
        ])->assertStatus(400);
    }

    /**
     * @return array{0: Topic, 1: Post}
     */
    private function createTopicInFeed(): array
    {
        $forum = Forum::factory()->create(['title' => 'Test forum']);

        $topic = Topic::factory()->create([
            'forum_id'   => $forum->id,
            'title'      => 'Test topic',
            'user_id'    => $this->user->id,
            'created_at' => now(),
        ]);

        $post = Post::factory()->create([
            'topic_id' => $topic->id,
            'user_id'  => $this->user->id,
            'text'     => 'Последнее сообщение темы',
            'ip'       => '127.0.0.1',
            'brow'     => 'test',
        ]);

        $topic->update(['last_post_id' => $post->id]);

        // Запись в ленте заводит наблюдатель темы, как на сайте
        Feed::query()->updateOrInsert([
            'relate_type' => Topic::$morphName,
            'relate_id'   => $topic->id,
        ], [
            'created_at' => $topic->created_at,
        ]);

        return [$topic, $post];
    }
}
