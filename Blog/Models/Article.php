<?php

declare(strict_types=1);

namespace Modules\Blog\Models;

use App\Attributes\NotFoundMessage;
use App\Casts\HtmlCast;
use App\Casts\TextCast;
use App\Models\Comment;
use App\Models\File;
use App\Models\Poll;
use App\Models\User;
use App\Services\ThumbnailService;
use App\Traits\AdultTrait;
use App\Traits\CommentableTrait;
use App\Traits\ConvertVideoTrait;
use App\Traits\FeedableTrait;
use App\Traits\FileableTrait;
use App\Traits\PollableTrait;
use App\Traits\SearchableTrait;
use App\Traits\SortableTrait;
use App\Traits\UploadTrait;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Class Article
 *
 * @property int              $id
 * @property int              $category_id
 * @property int              $user_id
 * @property string           $title
 * @property string           $slug
 * @property string           $text
 * @property int              $rating
 * @property int              $visits
 * @property int              $count_comments
 * @property CarbonImmutable  $created_at
 * @property ?CarbonImmutable $updated_at
 * @property bool             $active
 * @property bool             $draft
 * @property bool             $adult
 * @property ?CarbonImmutable $published_at
 * @property-read User                     $user
 * @property-read Collection<int, File>    $files
 * @property-read Collection<int, Comment> $comments
 * @property-read Collection<int, Poll>    $polls
 * @property-read Collection<int, Tag>     $tags
 * @property-read Poll                     $poll
 * @property-read Blog                     $category
 */
#[NotFoundMessage('blog::blogs.article_not_exist')]
class Article extends Model
{
    /** @use HasFactory<\Modules\Blog\Tests\Factories\ArticleFactory> */
    use HasFactory;

    use AdultTrait;
    use CommentableTrait;
    use PollableTrait;
    use FileableTrait;
    use FeedableTrait;
    use SearchableTrait;
    use SortableTrait;
    use ConvertVideoTrait;
    use UploadTrait;

    /**
     * The attributes that aren't mass assignable.
     */
    protected $guarded = [];

    /**
     * Директория загрузки файлов
     */
    public string $uploadPath = '/uploads/articles';

    /**
     * Counting field
     */
    public string $countingField = 'visits';

    /**
     * Morph name
     */
    public static string $morphName = 'articles';

    /**
     * Get the attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'title'        => TextCast::class,
            'active'       => 'bool',
            'published_at' => 'datetime',
            'user_id'      => 'int',
            'text'         => HtmlCast::class,
        ];
    }

    /**
     * Возвращает поля участвующие в поиске
     */
    public function searchableFields(): array
    {
        return ['title', 'text'];
    }

    /**
     * Возвращает список сортируемых полей
     */
    protected static function sortableFields(): array
    {
        return [
            'date'     => ['field' => 'created_at', 'label' => __('main.date')],
            'name'     => ['field' => 'title', 'label' => __('main.title')],
            'visits'   => ['field' => 'visits', 'label' => __('main.views')],
            'rating'   => ['field' => 'rating', 'label' => __('main.rating')],
            'comments' => ['field' => 'count_comments', 'label' => __('main.comments')],
        ];
    }

    /**
     * Get the slug
     */
    protected function slug(): Attribute
    {
        return Attribute::make(
            get: fn (string $value) => str_replace(['%id%', '%slug%'], [(string) $this->id, $value], setting('slug_template')),
            set: fn ($value) => Str::slug($this->title),
        );
    }

    /**
     * Scope a query to only include active records.
     */
    #[Scope]
    protected function active(Builder $query, bool $active = true): void
    {
        $query->where('active', $active);
    }

    /**
     * Возвращает связь пользователя
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withDefault();
    }

    /**
     * Возвращает связь категории блога
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Blog::class, 'category_id')->withDefault();
    }

    /**
     * Tags
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'article_tags', 'article_id', 'tag_id')
            ->withPivot('sort')
            ->orderBy('article_tags.sort');
    }

    /**
     * Пересобирает теги статьи, порядок сохраняется
     *
     * @param list<string> $names
     */
    public function syncTags(array $names): void
    {
        $tagIds = [];

        foreach (array_values(array_unique($names)) as $key => $name) {
            $tag = Tag::query()->firstOrCreate(['name' => Str::lower($name)]);
            $tagIds[$tag->id] = ['sort' => $key];
        }

        $this->tags()->sync($tagIds);
    }

    /**
     * Первая картинка статьи: превью по ширине блока, оригинал открывается в статье
     */
    public function getFirstImage(): ?HtmlString
    {
        $image = $this->files->first(static fn (File $file) => $file->isImage());

        if (! $image) {
            return null;
        }

        return new HtmlString('<img src="' . e($image->thumbnail(ThumbnailService::MEDIA)) . '" alt="' . e($this->title) . '" class="card-img-top">');
    }

    /**
     * Is new article
     */
    public function isNew(): bool
    {
        return $this->created_at->gt(now()->subDays(3));
    }

    /**
     * Is published
     */
    public function isPublished(): bool
    {
        return $this->published_at === null || ! $this->published_at->isFuture();
    }

    /**
     * Статья ждёт проверки или снята с публикации: открыть её может только администрация
     */
    public function awaitsReview(): bool
    {
        return ! $this->active && ! $this->draft && $this->published_at === null;
    }

    /**
     * Get text
     */
    public function getText(): HtmlString
    {
        return renderHtml($this->text, 'article-' . $this->id);
    }

    /**
     * Ссылка на страницу записи
     */
    public function getViewUrl(bool $absolute = true): string
    {
        return route('articles.view', ['slug' => $this->slug], $absolute);
    }

    /**
     * Путь до раздела записи
     *
     * @return array<int, array{title: string, url: string}>
     */
    public function getBreadcrumbs(bool $absolute = true): array
    {
        $breadcrumbs = [
            ['title' => __('blog::blogs.blogs'), 'url' => route('blogs.index', [], $absolute)],
        ];

        if ($this->category->parent->id) {
            $breadcrumbs[] = [
                'title' => $this->category->parent->name,
                'url'   => route('blogs.blog', ['id' => $this->category->parent->id], $absolute),
            ];
        }

        if ($this->category->id) {
            $breadcrumbs[] = [
                'title' => $this->category->name,
                'url'   => route('blogs.blog', ['id' => $this->category->id], $absolute),
            ];
        }

        return $breadcrumbs;
    }

    /**
     * Get text for share (RSS, API)
     */
    public function getShareText(): string
    {
        return absolutizeUrls((string) renderHtml($this->text));
    }

    /**
     * Удаление статьи и загруженных файлов
     */
    public function delete(): ?bool
    {
        return DB::transaction(function () {
            // Записи удаляются и пачкой, а ленивая загрузка в пачке запрещена
            $this->loadMissing(['comments.files', 'files']);

            $this->polls()->delete();

            $this->comments->each(static function (Comment $comment) {
                $comment->delete();
            });

            $this->files->each(static function (File $file) {
                $file->delete();
            });

            return parent::delete();
        });
    }
}
