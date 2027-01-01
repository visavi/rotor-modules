<?php

declare(strict_types=1);

namespace Modules\Photo\Models;

use App\Attributes\ClearsCache;
use App\Attributes\NotFoundMessage;
use App\Casts\HtmlCast;
use App\Casts\TextCast;
use App\Models\Comment;
use App\Models\File;
use App\Models\Poll;
use App\Models\User;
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
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * Class Photo
 *
 * @property int                  $id
 * @property int                  $user_id
 * @property string               $title
 * @property string               $text
 * @property int                  $rating
 * @property bool                 $closed
 * @property bool                 $adult
 * @property int                  $count_comments
 * @property CarbonImmutable      $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User                     $user
 * @property-read Collection<int, Comment> $comments
 * @property-read Collection<int, File>    $files
 * @property-read Collection<int, Poll>    $polls
 * @property-read Poll                     $poll
 */
#[NotFoundMessage('photo::photos.photo_not_exist')]
#[ClearsCache('statPhotos', 'recentPhotos')]
class Photo extends Model
{
    /** @use HasFactory<\Modules\Photo\Tests\Factories\PhotoFactory> */
    use HasFactory;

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
     * Директория загрузки файлов
     */
    public string $uploadPath = '/uploads/photos';

    /**
     * Morph name
     */
    public static string $morphName = 'photos';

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
            'comments' => ['field' => 'count_comments', 'label' => __('main.comments')],
            'rating'   => ['field' => 'rating', 'label' => __('main.rating')],
            'name'     => ['field' => 'title', 'label' => __('main.title')],
        ];
    }

    /**
     * Get the attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'title'   => TextCast::class,
            'user_id' => 'int',
            'closed'  => 'bool',
            'text'    => HtmlCast::class,
        ];
    }

    /**
     * Возвращает связь пользователя
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withDefault();
    }

    /**
     * Get text
     */
    public function getText(): HtmlString
    {
        return renderHtml($this->text, 'photo-' . $this->id);
    }

    /**
     * Ссылка на страницу записи
     */
    public function getViewUrl(bool $absolute = true): string
    {
        return route('photos.view', ['id' => $this->id], $absolute);
    }

    /**
     * Путь до раздела записи
     *
     * @return array<int, array{title: string, url: string}>
     */
    public function getBreadcrumbs(bool $absolute = true): array
    {
        return [
            ['title' => __('photo::photos.photos'), 'url' => route('photos.index', [], $absolute)],
        ];
    }

    /**
     * Удаление фото и загруженных файлов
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
