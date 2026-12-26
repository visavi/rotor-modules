<?php

namespace Modules\Blog\Tests\Feature;

use App\Models\Comment;
use App\Models\File;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Cache;
use Modules\Blog\Models\Article;
use Modules\Blog\Models\Blog;
use Modules\Blog\Models\Tag;
use Tests\ModuleTestCase;

class BlogSmokeTest extends ModuleTestCase
{
    protected string $moduleName = 'Blog';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Relation::morphMap([Article::$morphName => Article::class]);

        $this->user = User::factory()->create();
    }

    public function testPublishAndUnpublishDropDelay(): void
    {
        $article = Article::factory()->create(['user_id' => $this->user->id, 'active' => 0, 'published_at' => now()->addWeek()]);
        $reader = User::factory()->create();
        $boss = User::factory()->create(['level' => User::BOSS]);

        $this->actingAs($boss)->post('/admin/articles/' . $article->id . '/publish');
        $this->actingAs($reader)->get('/articles/' . $article->fresh()->slug)->assertOk();

        $article->update(['published_at' => now()->subDay()]);
        $this->actingAs($boss)->post('/admin/articles/' . $article->id . '/publish');
        $this->artisan('blog:activation');

        $this->assertDatabaseHas('articles', ['id' => $article->id, 'active' => 0]);
    }

    public function testCommentsOfHiddenArticleAreNotListed(): void
    {
        $article = Article::factory()->create(['user_id' => $this->user->id, 'active' => 1, 'title' => 'Снятая статья']);
        Comment::factory()->create(['relate_type' => Article::$morphName, 'relate_id' => $article->id, 'user_id' => $this->user->id, 'text' => 'Комментарий снятой']);

        $this->get('/articles/comments')->assertOk()->assertSee('Комментарий снятой');

        $article->update(['active' => 0]);

        $this->get('/articles/comments')->assertOk()->assertDontSee('Комментарий снятой');
        $this->actingAs($this->user)->get('/articles/active/comments')->assertOk()->assertDontSee('Комментарий снятой');
    }

    public function testIndex(): void
    {
        $this->get(route('blogs.index'))->assertOk();
    }

    public function testPublishWithoutAuthorRewardsNobody(): void
    {
        // Автора удалили, статья осталась: withDefault отдаёт пустую модель,
        // и increment на ней начислял награду всем пользователям сайта
        $this->overrideSetting('blog_point', 5);
        $this->overrideSetting('blog_money', 500);

        $article = Article::factory()->create(['user_id' => $this->user->id, 'active' => 0]);
        $bystander = User::factory()->create(['point' => 10, 'money' => 100]);
        User::query()->whereKey($this->user->id)->delete();

        $this->actingAs(User::factory()->create(['level' => User::ADMIN]))
            ->post('/admin/articles/' . $article->id . '/publish')
            ->assertRedirect(route('admin.articles.edit', ['id' => $article->id]));

        $this->assertTrue((bool) $article->fresh()->active);
        $this->assertSame(10, $bystander->fresh()->point);
        $this->assertSame(100, $bystander->fresh()->money);
    }

    public function testFirstImageEscapesTitle(): void
    {
        $article = Article::factory()->create([
            'user_id' => $this->user->id,
            'title'   => '" onload="alert(1)',
        ]);

        File::factory()->create([
            'relate_type' => Article::$morphName,
            'relate_id'   => $article->id,
            'path'        => '/uploads/articles/a.jpg',
            'extension'   => 'jpg',
            'user_id'     => $this->user->id,
        ]);

        // Заголовок пишет автор статьи: в атрибуте картинки он не должен закрывать кавычку
        $this->assertSame(
            '<img src="/uploads/articles/a.jpg" alt="&quot; onload=&quot;alert(1)" class="card-img-top">',
            (string) $article->fresh()->getFirstImage(),
        );
    }

    public function testCategory(): void
    {
        $blog = Blog::factory()->create(['name' => 'Test category']);

        $this->get(route('blogs.blog', ['id' => $blog->id]))->assertOk();
    }

    public function testCategoryWithArraySorting(): void
    {
        // ?sort[]= приходит массивом: он уходил в ссылки сортировки и ронял шаблон
        $blog = Blog::factory()->create(['name' => 'Test category']);

        $this->get(route('blogs.blog', ['id' => $blog->id]) . '?sort[]=x&order[]=y')->assertOk();
    }

    public function testArticle(): void
    {
        $blog = Blog::factory()->create(['name' => 'Test category']);

        $article = Article::factory()->create([
            'category_id' => $blog->id,
            'user_id'     => $this->user->id,
            'title'       => 'Test article',
            'slug'        => 'test-article',
            'text'        => 'Test article text',
            'created_at'  => now()->timestamp,
        ]);

        $this->get($article->getViewUrl())->assertOk();
    }

    public function testNewComments(): void
    {
        // Адрес как в других разделах; /articles/comments не принимается за статью
        $this->get(route('articles.new-comments'))->assertOk();
        $this->assertSame(url('/articles/comments'), route('articles.new-comments'));

        $this->get('/articles/new/comments')->assertRedirect('/articles/comments');
    }

    public function testDeleteHintInNewCommentsIsTranslated(): void
    {
        $admin = User::factory()->boss()->create(['language' => 'en']);
        $article = Article::factory()->create();
        Comment::factory()->create(['relate_type' => Article::$morphName, 'relate_id' => $article->id, 'user_id' => $admin->id]);

        $this->actingAs($admin)->get(route('articles.new-comments'))
            ->assertOk()
            ->assertSee('title="Delete"', false)
            ->assertDontSee('title="Удалить"', false);
    }

    public function testCommentToInactiveArticleIsRejected(): void
    {
        // Форма к неопубликованной статье не выводится, но запрос можно отправить напрямую
        $blog = Blog::factory()->create(['name' => 'Test category']);

        $article = Article::factory()->create([
            'category_id' => $blog->id,
            'user_id'     => $this->user->id,
            'title'       => 'Draft article',
            'slug'        => 'draft-article',
            'text'        => 'Text',
            'active'      => false,
            'created_at'  => now(),
        ]);

        $this->actingAs(User::factory()->create())
            ->post(route('articles.add-comment', ['id' => $article->id]), ['msg' => 'Комментарий к черновику'])
            ->assertSee(__('main.record_not_active'));

        $this->assertDatabaseMissing('comments', ['relate_id' => $article->id]);
    }

    public function testApiCommentFeedHidesInactiveArticle(): void
    {
        // Заголовок неопубликованной статьи в ленту не попадает
        $blog = Blog::factory()->create(['name' => 'Test category']);

        foreach ([true, false] as $active) {
            $article = Article::factory()->create([
                'category_id' => $blog->id,
                'user_id'     => $this->user->id,
                'title'       => $active ? 'Public article' : 'Draft article',
                'slug'        => 'article',
                'text'        => 'Text',
                'active'      => $active,
                'created_at'  => now(),
            ]);

            Comment::factory()->create([
                'relate_type' => Article::$morphName,
                'relate_id'   => $article->id,
                'text'        => 'Comment',
                'user_id'     => $this->user->id,
                'ip'          => '127.0.0.1',
                'brow'        => 'test',
                'created_at'  => now()->addSeconds((int) $active),
            ]);
        }

        $this->getJson('/api/comments?type=' . Article::$morphName)
            ->assertOk()
            ->assertJsonPath('data.0.relate.title', 'Public article')
            ->assertJsonPath('data.1.relate', null);
    }

    public function testTagCloudOrderIsStableBetweenViews(): void
    {
        // Облако перемешано, но не скачет при обновлении страницы
        $blog = Blog::factory()->create(['name' => 'Test category']);
        $article = Article::factory()->create([
            'category_id' => $blog->id,
            'user_id'     => $this->user->id,
            'title'       => 'Test article',
            'slug'        => 'test-article',
            'text'        => 'Text',
            'active'      => true,
            'created_at'  => now(),
        ]);

        foreach (range(1, 10) as $i) {
            $article->tags()->attach(Tag::factory()->create(['name' => 'tag' . $i])->id, ['sort' => $i]);
        }

        $order = fn () => preg_match_all('~/blogs/tags/(tag\d+)~', (string) $this->get(route('blogs.tags'))->assertOk()->getContent(), $m) ? $m[1] : [];

        $first = $order();

        $this->assertCount(10, $first);
        $this->assertSame($first, $order());
    }

    public function testTagPageHidesDrafts(): void
    {
        $blog = Blog::factory()->create(['name' => 'Test category']);
        $tag = Tag::factory()->create(['name' => 'rotor']);

        foreach (['Public article' => true, 'Draft article' => false] as $title => $active) {
            Article::factory()->create([
                'category_id' => $blog->id,
                'user_id'     => $this->user->id,
                'title'       => $title,
                'slug'        => 'article',
                'text'        => 'Text',
                'active'      => $active,
                'created_at'  => now(),
            ])->tags()->attach($tag->id, ['sort' => 0]);
        }

        $this->get(route('blogs.tag', ['tag' => 'rotor']))
            ->assertOk()
            ->assertSee('Public article')
            ->assertDontSee('Draft article');
    }

    public function testPublishingClearsTagCloud(): void
    {
        // Облако считает только опубликованные — публикация должна его пересобрать
        Cache::put('tagCloud', ['stale' => 1], 3600);

        $article = Article::factory()->create([
            'category_id' => Blog::factory()->create(['name' => 'Test category'])->id,
            'user_id'     => $this->user->id,
            'title'       => 'Draft',
            'slug'        => 'draft',
            'text'        => 'Text',
            'active'      => false,
            'created_at'  => now(),
        ]);

        $article->update(['active' => true]);

        $this->assertFalse(Cache::has('tagCloud'));
    }

    public function testUserPagesAreClosedForGuests(): void
    {
        // Страницы пользователя только авторизованным — гостю 403
        $routes = ['articles.user-articles', 'articles.user-comments', 'blogs.authors'];

        foreach ($routes as $route) {
            $this->get(route($route, ['user' => $this->user->login]))->assertForbidden();
        }

        $this->actingAs($this->user);

        foreach ($routes as $route) {
            $this->get(route($route, ['user' => $this->user->login]))->assertOk();
        }
    }

    public function testPendingArticlesAreHiddenFromOthers(): void
    {
        // ?active=0 открывал чужие статьи на проверке и черновики
        Article::factory()->create([
            'category_id' => Blog::factory()->create(['name' => 'Test category'])->id,
            'user_id'     => $this->user->id,
            'title'       => 'Секретный черновик',
            'slug'        => 'secret-draft',
            'text'        => 'Text',
            'active'      => false,
            'created_at'  => now(),
        ]);

        $url = route('articles.user-articles', ['user' => $this->user->login, 'active' => 0]);

        $this->actingAs(User::factory()->create())->get($url)->assertOk()->assertDontSee('Секретный черновик');
        $this->actingAs($this->user)->get($url)->assertOk()->assertSee('Секретный черновик');
    }

    public function testRssAndUserArticlesWithSeveralArticles(): void
    {
        // Несколько статей: на одной защита от ленивой загрузки не включается
        $category = Blog::factory()->create(['name' => 'Test category']);

        foreach (['first', 'second'] as $slug) {
            Article::factory()->create([
                'category_id' => $category->id,
                'user_id'     => $this->user->id,
                'title'       => 'Article ' . $slug,
                'slug'        => $slug,
                'text'        => 'Text',
                'active'      => true,
                'created_at'  => now(),
            ]);
        }

        $this->get(route('blogs.rss'))->assertOk();
        $this->actingAs($this->user)->get(route('articles.user-articles', ['user' => $this->user->login]))->assertOk();
    }

    public function testSeveralRecordsWithCommentsAreDeleted(): void
    {
        $articles = Article::factory()->count(2)->create();
        Comment::factory()->count(2)->create([
            'relate_type' => Article::$morphName,
            'relate_id'   => $articles->firstOrFail()->id,
        ]);

        // Пачка: ленивая загрузка комментариев и файлов в ней запрещена
        Article::query()->whereKey($articles->modelKeys())->get()->each->delete();

        $this->assertDatabaseMissing('articles', ['id' => $articles->firstOrFail()->id]);
        $this->assertDatabaseMissing('comments', ['relate_type' => Article::$morphName]);
    }
}
