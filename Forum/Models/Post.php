<?php

declare(strict_types=1);

namespace Modules\Forum\Models;

use App\Attributes\NotFoundMessage;
use App\Casts\HtmlCast;
use App\Models\File;
use App\Models\Poll;
use App\Models\User;
use App\Traits\CappableTrait;
use App\Traits\ConvertVideoTrait;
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
 * Class Post
 *
 * @property int                  $id
 * @property int                  $topic_id
 * @property int                  $user_id
 * @property string               $text
 * @property int                  $rating
 * @property CarbonImmutable      $created_at
 * @property string               $ip
 * @property string               $brow
 * @property int                  $edit_user_id
 * @property CarbonImmutable|null $updated_at
 * @property-read User             $user
 * @property-read Collection<int, File> $files
 * @property-read Collection<int, Poll> $polls
 * @property-read Poll                  $poll
 * @property-read Topic                 $topic
 * @property-read User                  $editUser
 */
#[NotFoundMessage('forum::forums.post_not_exist')]
class Post extends Model
{
    /** @use HasFactory<\Modules\Forum\Tests\Factories\PostFactory> */
    use HasFactory;

    use PollableTrait;
    use FileableTrait;
    use ConvertVideoTrait;
    use SearchableTrait;
    use SortableTrait;
    use UploadTrait;
    use CappableTrait;

    /**
     * The attributes that aren't mass assignable.
     */
    protected $guarded = [];

    /**
     * Директория загрузки файлов
     */
    public string $uploadPath = '/uploads/forums';

    /**
     * Morph name
     */
    public static string $morphName = 'posts';

    /**
     * Возвращает поля участвующие в поиске
     */
    public function searchableFields(): array
    {
        return ['text'];
    }

    /**
     * Возвращает список сортируемых полей
     */
    protected static function sortableFields(): array
    {
        return [
            'date'   => ['field' => 'created_at', 'label' => __('main.date')],
            'rating' => ['field' => 'rating', 'label' => __('main.rating')],
        ];
    }

    /**
     * Get the attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'user_id'    => 'int',
            'text'       => HtmlCast::class,
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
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
     * Возвращает связь пользователя
     */
    public function editUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edit_user_id')->withDefault();
    }

    /**
     * Возвращает топик
     */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class, 'topic_id')->withDefault();
    }

    /**
     * Get text
     */
    public function getText(): HtmlString
    {
        return renderHtml($this->text, 'post-' . $this->id);
    }

    /**
     * Адрес сообщения в теме
     */
    public function getViewUrl(bool $absolute = true): string
    {
        return route('topics.topic', ['id' => $this->topic_id, 'pid' => $this->id], $absolute);
    }

    /**
     * Get text for share (RSS, API)
     */
    public function getShareText(): string
    {
        return absolutizeUrls((string) renderHtml($this->text));
    }

    /**
     * Удаление поста и загруженных файлов
     */
    public function delete(): ?bool
    {
        return DB::transaction(function () {
            // Записи удаляются и пачкой, а ленивая загрузка в пачке запрещена
            $this->loadMissing('files');

            $this->polls()->delete();

            $this->files->each(static function (File $file) {
                $file->delete();
            });

            return parent::delete();
        });
    }
}
