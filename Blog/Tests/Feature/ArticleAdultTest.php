<?php

namespace Modules\Blog\Tests\Feature;

use App\Models\File;
use App\Models\User;
use App\Services\AdultService;
use App\Services\FeedService;
use App\Support\Registry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Modules\Blog\Models\Article;
use Modules\Blog\Models\Blog;
use Tests\ModuleTestCase;

class ArticleAdultTest extends ModuleTestCase
{
    protected string $moduleName = 'Blog';

    private User $author;

    private Article $article;

    protected function setUp(): void
    {
        parent::setUp();

        Relation::morphMap([Article::$morphName => Article::class]);
        Registry::feed(Article::class, (require base_path('modules/Blog/module.php'))['models'][Article::class]['feed']);

        $this->overrideSetting('adult_content', AdultService::ALL);
        $this->overrideSetting('slug_template', '%id%-%slug%');
        $this->overrideSetting('blog_create', 1);
        $this->overrideSetting('article_moderation', 0);
        $this->overrideSetting('blog_title_min', 3);
        $this->overrideSetting('blog_title_max', 50);
        $this->overrideSetting('blog_text_min', 3);
        $this->overrideSetting('blog_text_max', 5000);
        $this->overrideSetting('blog_tag_min', 2);
        $this->overrideSetting('blog_tag_max', 20);
        $this->overrideSetting('floodstime', 0);

        $this->author = User::factory()->create();
        $this->article = Article::factory()->create([
            'category_id' => Blog::factory()->create(['parent_id' => 0])->id,
            'user_id'     => $this->author->id,
            'title'       => 'Взрослая статья',
            'slug'        => 'Взрослая статья',
            'text'        => '<p>Секретный текст</p>',
            'adult'       => true,
        ]);

        File::factory()->create([
            'relate_id'   => $this->article->id,
            'relate_type' => Article::$morphName,
            'path'        => '/uploads/articles/adult-secret.jpg',
            'name'        => 'adult-secret.jpg',
            'size'        => 4,
            'extension'   => 'jpg',
            'mime_type'   => 'image/jpeg',
            'user_id'     => $this->author->id,
        ]);
    }

    public function testContentIsHiddenEverywhere(): void
    {
        foreach ($this->pages() as $url => $content) {
            $this->assertStringContainsString('Взрослая статья', $content, $url);
            $this->assertStringNotContainsString('Секретный', $content, $url);
            $this->assertStringNotContainsString('adult-secret', $content, $url);
        }

        $this->getJson('/api/articles/' . $this->article->id)->assertJsonPath('data.adult_hidden', true);
    }

    public function testContentIsOpenWhenConfirmedOrDisabled(): void
    {
        $this->actingAs(User::factory()->create(['adult_at' => now()]));

        foreach ($this->pages() as $url => $content) {
            $this->assertStringContainsString('Секретный', $content, $url);
        }

        auth()->logout();
        $this->overrideSetting('adult_content', AdultService::DISABLED);

        foreach ($this->pages() as $url => $content) {
            $this->assertStringContainsString('Секретный', $content, $url);
            $this->assertStringNotContainsString('18+', $content, $url);
        }
    }

    public function testAuthorSetsAndRemovesMark(): void
    {
        $data = ['category_id' => $this->article->category_id, 'title' => 'Новая статья', 'text' => 'Текст статьи', 'tags' => ['тег']];

        $this->actingAs($this->author)->get(route('blogs.create'))->assertOk()->assertSee('name="adult"', false);
        $this->post(route('blogs.create'), $data + ['adult' => 1])->assertSessionHasNoErrors();
        $article = Article::query()->where('title', 'Новая статья')->firstOrFail();
        $this->assertTrue($article->adult);

        $this->post(route('articles.edit', ['id' => $article->id]), $data + ['adult' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($article->refresh()->adult);
    }

    /**
     * Все места, где выводится текст статьи
     *
     * @return array<string, string>
     */
    private function pages(): array
    {
        $pages = [];

        foreach ([$this->article->getViewUrl(), route('blogs.blog', ['id' => $this->article->category_id]), route('blogs.main'), route('blogs.rss'), '/api/articles/' . $this->article->id, '/api/articles'] as $url) {
            // В json кириллица приходит кодами \uXXXX
            $pages[$url] = (string) preg_replace_callback('/\\\\u([0-9a-f]{4})/i', static fn (array $m): string => mb_chr((int) hexdec($m[1])), (string) $this->get($url)->assertOk()->getContent());
        }

        /** @var Model $post */
        $post = Article::query()->with('user', 'files', 'category.parent')->findOrFail($this->article->id);

        return $pages + [
            'лента' => (new FeedService())->render(new Collection([$post]))->implode(''),
            'поиск' => view('blog::search/_articles', compact('post'))->render(),
        ];
    }
}
