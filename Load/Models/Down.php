<?php

declare(strict_types=1);

namespace Modules\Load\Models;

use App\Attributes\ClearsCache;
use App\Attributes\NotFoundMessage;
use App\Casts\HtmlCast;
use App\Casts\TextCast;
use App\Models\Comment;
use App\Models\File;
use App\Models\Poll;
use App\Models\User;
use App\Traits\AddFileToArchiveTrait;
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
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Modules\Load\Services\DownPurchaseService;

/**
 * Class Down
 *
 * @property int                  $id
 * @property int                  $category_id
 * @property string               $title
 * @property string               $text
 * @property int                  $user_id
 * @property int                  $count_comments
 * @property int                  $rating
 * @property int                  $loads
 * @property bool                 $active
 * @property array                $links
 * @property int                  $price
 * @property bool                 $adult
 * @property CarbonImmutable      $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User                       $user
 * @property-read Collection<int, File>      $files
 * @property-read Collection<int, Comment>   $comments
 * @property-read Collection<int, Poll>      $polls
 * @property-read Poll                       $poll
 * @property-read Load                       $category
 */
#[NotFoundMessage('load::loads.down_not_exist')]
#[ClearsCache('statLoads', 'recentDowns')]
class Down extends Model
{
    /** @use HasFactory<\Modules\Load\Tests\Factories\DownFactory> */
    use HasFactory;

    use AddFileToArchiveTrait;
    use AdultTrait;
    use CommentableTrait;
    use ConvertVideoTrait;
    use FeedableTrait;
    use FileableTrait;
    use PollableTrait;
    use SearchableTrait;
    use SortableTrait;
    use UploadTrait;

    /**
     * The attributes that aren't mass assignable.
     */
    protected $guarded = [];

    /**
     * Значения по умолчанию, как в миграции: новая загрузка ждёт проверки
     * и без явного active не должна попасть в поиск
     */
    protected $attributes = [
        'active' => false,
        'price'  => 0,
    ];

    /**
     * Директория загрузки файлов
     */
    public string $uploadPath = '/uploads/files';

    /**
     * Counting field
     */
    public string $countingField = 'loads';

    /**
     * Morph name
     */
    public static string $morphName = 'downs';

    /**
     * Get the attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'title'   => TextCast::class,
            'active'  => 'bool',
            'links'   => 'array',
            'price'   => 'int',
            'user_id' => 'int',
            'text'    => HtmlCast::class,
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
            'loads'    => ['field' => 'loads', 'label' => __('main.downloads')],
            'name'     => ['field' => 'title', 'label' => __('main.title')],
            'rating'   => ['field' => 'rating', 'label' => __('main.rating')],
            'comments' => ['field' => 'count_comments', 'label' => __('main.comments')],
        ];
    }

    /**
     * Scope a query to only include active records.
     */
    #[Scope]
    protected function active(Builder $query, bool $type = true): void
    {
        $query->where('active', $type);
    }

    /**
     * Возвращает связь пользователя
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withDefault();
    }

    /**
     * Возвращает категорию загрузок
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Load::class, 'category_id')->withDefault();
    }

    /**
     * Get text
     */
    public function getText(): HtmlString
    {
        return renderHtml($this->text, 'down-' . $this->id);
    }

    /**
     * Ссылка на страницу записи
     */
    public function getViewUrl(bool $absolute = true): string
    {
        return route('downs.view', ['id' => $this->id], $absolute);
    }

    /**
     * Путь до раздела записи
     *
     * @return array<int, array{title: string, url: string}>
     */
    public function getBreadcrumbs(bool $absolute = true): array
    {
        $breadcrumbs = [
            ['title' => __('load::loads.loads'), 'url' => route('loads.index', [], $absolute)],
        ];

        if ($this->category->parent->id) {
            $breadcrumbs[] = [
                'title' => $this->category->parent->name,
                'url'   => route('loads.load', ['id' => $this->category->parent->id], $absolute),
            ];
        }

        if ($this->category->id) {
            $breadcrumbs[] = [
                'title' => $this->category->name,
                'url'   => route('loads.load', ['id' => $this->category->id], $absolute),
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
     * Платная ли загрузка: назначена цена и есть что продавать
     *
     * Файл могли удалить уже после сохранения — тогда цена нигде не действует,
     * а с новым файлом возвращается
     */
    public function isPaid(): bool
    {
        return $this->price > 0 && $this->hasPaidContent();
    }

    /**
     * Закрыты ли файлы до покупки: автору и администрации платить не нужно
     */
    public function isLocked(?User $user = null): bool
    {
        if (! $this->isPaid()) {
            return false;
        }

        $user ??= auth()->user();

        return ! $user
            || ($this->user_id !== $user->id
                && ! $user->isAdmin(User::ADMIN)
                && ! app(DownPurchaseService::class)->has($user, $this));
    }

    /**
     * Файлы, которые получает покупатель: картинки и вставленное в описание видят все
     *
     * @return Collection<int, File>
     */
    public function getPaidFiles(): Collection
    {
        return $this->files->reject(fn (File $file) => $file->isImage() || str_contains($this->text ?? '', $file->path));
    }

    /**
     * Есть ли что продавать: то, что и так видят все, покупать незачем
     */
    public function hasPaidContent(): bool
    {
        return $this->links || $this->getPaidFiles()->isNotEmpty();
    }

    /**
     * Медиафайлы записи: видео платной загрузки до покупки не отдаётся —
     * слайдер, лента, RSS и API берут список отсюда
     *
     * @return Collection<int, File>
     */
    public function getMedia(): Collection
    {
        $locked = $this->isLocked();

        return $this->files->filter(static fn (File $file) => $file->isImage() || ($file->isVideo() && ! $locked));
    }

    /**
     * Is new file
     */
    public function isNew(): bool
    {
        return $this->created_at->gt(now()->subDays(3));
    }

    /**
     * Удаление загрузки и загруженных файлов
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
