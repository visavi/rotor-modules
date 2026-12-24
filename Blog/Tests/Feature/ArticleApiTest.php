<?php

namespace Modules\Blog\Tests\Feature;

use App\Models\Comment;
use App\Models\User;
use App\Support\Registry;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Modules\Blog\Models\Article;
use Modules\Blog\Models\Blog;
use Modules\Blog\Models\Tag;
use Tests\ModuleTestCase;

class ArticleApiTest extends ModuleTestCase
{
    protected string $moduleName = 'Blog';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Relation::morphMap([Article::$morphName => Article::class]);

        // Типы регистрирует ModuleServiceProvider, в тестах модуль поднимается вручную
        Registry::ratingType(Article::$morphName);

        $this->user = User::factory()->create();
    }

    public function testCommentsOfHiddenArticleAreClosedInApi(): void
    {
        $article = $this->createArticle();
        $comment = Comment::factory()->create(['relate_type' => Article::$morphName, 'relate_id' => $article->id, 'user_id' => User::factory()]);

        $this->getJson('/api/comments')->assertOk()->assertJsonPath('data.0.id', $comment->id);
        $this->getJson('/api/comments/' . $comment->id)->assertOk();

        $article->update(['active' => false]);

        $this->getJson('/api/comments')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/comments/' . $comment->id)->assertNotFound();
        $this->actingAs($this->user)->getJson('/api/comments/' . $comment->id)->assertOk();
    }

    public function testHiddenArticleIsOnlyForAuthorAndAdmin(): void
    {
        $draft = $this->createArticle();
        $draft->update(['active' => false, 'draft' => true]);
        $delayed = $this->createArticle();
        $delayed->update(['published_at' => now()->addDay()]);

        foreach ([$draft, $delayed] as $article) {
            $this->getJson('/api/articles/' . $article->id)->assertForbidden();
            $this->get('/articles/' . $article->slug)->assertForbidden();
        }

        $this->actingAs(User::factory()->create())->get('/articles/' . $draft->slug)->assertForbidden();
        $this->actingAs($this->user)->get('/articles/' . $draft->slug)->assertOk();
        $this->actingAs(User::factory()->create(['level' => User::EDITOR]))->get('/articles/' . $delayed->slug)->assertOk();
    }

    public function testViewIsAvailableForGuests(): void
    {
        $article = $this->createArticle();

        $response = $this->getJson('/api/articles/' . $article->slug);

        $response->assertOk();
        $response->assertJsonPath('data.id', $article->id);
        $response->assertJsonPath('data.title', 'Test article');
        $response->assertJsonPath('data.url', $article->getViewUrl());
        $response->assertJsonPath('data.user.login', $this->user->login);
        $response->assertJsonPath('data.breadcrumbs.0.title', __('blog::blogs.blogs'));
        $response->assertJsonPath('data.breadcrumbs.1.title', 'Test category');
        // Категория записи приходит объектом, как раздел у темы форума
        $response->assertJsonPath('data.category_id', $article->category_id);
        $response->assertJsonPath('data.category.name', 'Test category');
        $response->assertJsonPath('data.category.url', route('blogs.blog', ['id' => $article->category_id]));
        $response->assertJsonPath('data.category.parent', null);
        $response->assertJsonPath('data.vote.value', null);
        $response->assertJsonStructure(['data', 'comments' => ['data', 'links', 'meta']]);
    }

    public function testViewAcceptsIdInsteadOfSlug(): void
    {
        $article = $this->createArticle();

        $this->getJson('/api/articles/' . $article->id)
            ->assertOk()
            ->assertJsonPath('data.id', $article->id);
    }

    public function testViewReturnsTags(): void
    {
        $article = $this->createArticle();
        $tag = Tag::factory()->create(['name' => 'laravel']);
        $article->tags()->attach($tag->id, ['sort' => 1]);

        $response = $this->getJson('/api/articles/' . $article->slug);

        $response->assertOk();
        $response->assertJsonPath('data.tags.0.name', 'laravel');
        $response->assertJsonPath('data.tags.0.url', route('blogs.tag', ['tag' => 'laravel']));
    }

    public function testViewReturnsCommentsPaginated(): void
    {
        $article = $this->createArticle();

        $first = $this->addComment($article, 'First comment');
        $this->addComment($article, 'Second comment', $first->id);

        $response = $this->getJson('/api/articles/' . $article->slug . '?per_page=1');

        $response->assertOk();
        $response->assertJsonCount(1, 'comments.data');
        $response->assertJsonPath('comments.meta.total', 2);
        $response->assertJsonPath('comments.data.0.parent_id', null);

        $this->getJson('/api/articles/' . $article->slug . '?per_page=1&page=2')
            ->assertOk()
            ->assertJsonPath('comments.data.0.parent_id', $first->id);
    }

    public function testViewReturnsVoteOfCurrentUser(): void
    {
        $article = $this->createArticle();
        $voter = User::factory()->create(['apikey' => Str::random(32)]);

        $this->postJson('/api/rating', [
            'type' => Article::$morphName,
            'id'   => $article->id,
            'vote' => '+',
        ], ['Authorization' => 'Bearer ' . $voter->apikey])->assertOk();

        $this->getJson('/api/articles/' . $article->slug, ['Authorization' => 'Bearer ' . $voter->apikey])
            ->assertOk()
            ->assertJsonPath('data.vote.value', '+')
            ->assertJsonPath('data.vote.own', false)
            ->assertJsonPath('data.rating', 1);
    }

    public function testIndexFiltersByCategory(): void
    {
        $article = $this->createArticle();

        $other = Blog::factory()->create(['name' => 'Other category']);
        Article::factory()->create([
            'category_id' => $other->id,
            'user_id'     => $this->user->id,
            'title'       => 'Other article',
            'slug'        => 'other-article',
            'text'        => 'Other article text',
            'active'      => true,
            'created_at'  => now(),
        ]);

        $this->getJson('/api/articles')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->getJson('/api/articles?category_id=' . $article->category_id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Test article');
    }

    public function testCategoriesReturnTree(): void
    {
        $parent = Blog::factory()->create(['name' => 'Parent category']);
        Blog::factory()->create(['name' => 'Child category', 'parent_id' => $parent->id]);

        $this->getJson('/api/blogs')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Parent category')
            ->assertJsonPath('data.0.url', route('blogs.blog', ['id' => $parent->id]))
            ->assertJsonPath('data.0.children.0.name', 'Child category');
    }

    public function testViewNotFound(): void
    {
        $this->getJson('/api/articles/100-missing')->assertStatus(404);
    }

    private function createArticle(): Article
    {
        $blog = Blog::factory()->create(['name' => 'Test category']);

        return Article::factory()->create([
            'category_id' => $blog->id,
            'user_id'     => $this->user->id,
            'title'       => 'Test article',
            'slug'        => 'test-article',
            'text'        => 'Test article text',
            'active'      => true,
            'created_at'  => now(),
        ]);
    }

    private function addComment(Article $article, string $text, ?int $parentId = null): Comment
    {
        return Comment::factory()->create([
            'relate_type' => Article::$morphName,
            'relate_id'   => $article->id,
            'parent_id'   => $parentId,
            'text'        => $text,
            'user_id'     => $this->user->id,
            'created_at'  => now(),
            'ip'          => '127.0.0.1',
            'brow'        => 'test',
        ]);
    }

    public function testListFiltersByUserAndTag(): void
    {
        $own = $this->createArticle();
        $other = $this->createArticle();
        $other->update(['user_id' => User::factory()->create()->id]);

        $tag = Tag::factory()->create(['name' => 'laravel']);
        $other->tags()->attach($tag->id, ['sort' => 0]);

        // Списки пользователя — только с токеном, как страницы сайта
        $this->getJson('/api/articles?user=' . $this->user->login)->assertForbidden();
        $this->actingAs($this->user);

        $this->getJson('/api/articles?user=' . $this->user->login)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $own->id);

        $this->getJson('/api/articles?tag=laravel')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $other->id);
    }

    public function testTagsCloudAndSuggest(): void
    {
        $first = $this->createArticle();
        $second = $this->createArticle();

        $php = Tag::factory()->create(['name' => 'php']);
        $phpstan = Tag::factory()->create(['name' => 'phpstan']);
        $first->tags()->attach([$php->id => ['sort' => 0], $phpstan->id => ['sort' => 1]]);
        $second->tags()->attach($php->id, ['sort' => 0]);

        // Облако — по частоте, а не вперемешку, как на сайте
        $this->getJson('/api/tags')
            ->assertOk()
            ->assertJsonPath('data.0', ['name' => 'php', 'count' => 2])
            ->assertJsonPath('data.1', ['name' => 'phpstan', 'count' => 1]);

        $this->getJson('/api/tags?query=phps')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'phpstan');

        // Подсказки — от двух букв, как на сайте
        $this->getJson('/api/tags?query=p')->assertOk()->assertJsonCount(0, 'data');

        // Числовой тег приходит строкой, а не роняет ответ
        $year = Tag::factory()->create(['name' => '2026']);
        $second->tags()->attach($year->id, ['sort' => 1]);

        $this->getJson('/api/tags?query=20')->assertOk()->assertJsonPath('data.0.name', '2026');

        // Тег одних черновиков не предлагается: по нему список статей пуст
        $draft = $this->createArticle();
        $draft->update(['active' => false]);
        $draftTag = Tag::factory()->create(['name' => 'draftonly']);
        $draft->tags()->attach([$draftTag->id => ['sort' => 0], $php->id => ['sort' => 1]]);
        Cache::forget('tagCloud');

        $this->getJson('/api/tags?query=draft')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/tags')
            ->assertOk()
            ->assertJsonMissing(['name' => 'draftonly'])
            ->assertJsonPath('data.0', ['name' => 'php', 'count' => 2]);
    }

    public function testArrayTagParametersAreIgnored(): void
    {
        // Массив вместо строки в адресе раньше ронял страницу с 500
        $this->getJson('/api/articles?tag[]=php')->assertOk();
        $this->getJson('/blogs/tags-search?query[]=php')->assertOk();
        $this->getJson('/api/tags?query[]=php', ['Authorization' => 'Bearer ' . User::factory()->create(['apikey' => Str::random(32)])->apikey])->assertOk();
    }
}
