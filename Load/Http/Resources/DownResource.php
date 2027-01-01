<?php

declare(strict_types=1);

namespace Modules\Load\Http\Resources;

use App\Http\Resources\AuthorResource;
use App\Http\Resources\Concerns\ResolvesAttachments;
use App\Http\Resources\FileResource;
use App\Models\File;
use App\Services\AdultService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Load\Models\Down;

/** @mixin Down */
class DownResource extends JsonResource
{
    use ResolvesAttachments;

    public function toArray(Request $request): array
    {
        // Гостю скачивание можно запретить настройкой, платное закрыто до покупки
        $locked = $this->isLocked();
        $hidden = $this->isAdultHidden();
        $allowDownload = ! $locked && ! $hidden && (auth()->check() || setting('down_guest_download'));

        return [
            'id'    => $this->id,
            'title' => $this->title,
            'text'  => $hidden ? null : absolutizeUrls($this->text),
            // Запись 18+; adult_hidden — содержимое скрыто, пока возраст не подтверждён
            'adult'        => AdultService::marked($this->resource),
            'adult_hidden' => $hidden,
            'url'          => $this->getViewUrl(),
            'breadcrumbs'  => $this->getBreadcrumbs(),
            'category_id'  => $this->category_id,
            // Категория записи, как раздел у темы форума
            'category' => LoadResource::make($this->whenLoaded('category')),
            'rating'   => $this->rating,
            'vote'     => [
                'type'  => Down::$morphName,
                'id'    => $this->id,
                'value' => $this->getAttribute('vote'),
                'own'   => $this->user_id === auth()->id(),
            ],
            // Непроверенная загрузка видна только автору и администрации
            'active'         => (bool) $this->active,
            'downloads'      => $this->loads,
            'comments_count' => $this->count_comments,
            'user'           => AuthorResource::make($this->user),
            'media'          => FileResource::collection($hidden ? collect() : $this->resolveMedia($this->resource)),
            // Цена в деньгах сайта, is_locked — файлы закрыты до покупки
            'price'     => $this->isPaid() ? $this->price : 0,
            'is_locked' => $locked,
            // Дистрибутив отдаётся ссылкой на роут скачивания: прямой путь обошёл бы
            // счётчик загрузок и запрет скачивания гостям
            'can_download' => (bool) $allowDownload,
            'files'        => $hidden ? [] : $this->downloadFiles($allowDownload),
            'links'        => $hidden ? [] : $this->downloadLinks($allowDownload),
            'created_at'   => dateFixed($this->created_at, 'c', true),
            'updated_at'   => dateFixed($this->updated_at, 'c', true),
        ];
    }

    /**
     * Файлы дистрибутива
     */
    private function downloadFiles(bool $allowDownload): array
    {
        return $this->resolveFiles($this->resource)
            ->map(fn (File $file) => [
                'id'           => $file->id,
                'name'         => e($file->name),
                'size'         => $file->size,
                'extension'    => $file->extension,
                'mime_type'    => $file->mime_type,
                'download_url' => $allowDownload
                    ? route('downs.download', ['id' => $this->id, 'fid' => $file->id])
                    : null,
                // Содержимое архива можно посмотреть до скачивания, но только авторизованным
                'archive_url' => $file->extension === 'zip' && auth()->check() && ! $this->isLocked()
                    ? route('downs.zip', ['id' => $this->id, 'fid' => $file->id])
                    : null,
            ])
            ->values()
            ->all();
    }

    /**
     * Внешние ссылки на скачивание
     */
    private function downloadLinks(bool $allowDownload): array
    {
        $links = [];

        foreach ($this->links ?? [] as $linkId => $link) {
            $links[] = [
                'name'         => basename((string) $link),
                'download_url' => $allowDownload
                    ? route('downs.download-link', ['id' => $this->id, 'lid' => $linkId])
                    : null,
            ];
        }

        return $links;
    }
}
