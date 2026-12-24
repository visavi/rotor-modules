<?php

declare(strict_types=1);

namespace Modules\Forum\Http\Resources;

use App\Http\Resources\AuthorResource;
use App\Http\Resources\FileResource;
use App\Models\File;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Forum\Models\Post;

/** @mixin Post */
class PostResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $text = absolutizeUrls($this->text);

        return [
            'id' => $this->id,
            // Тема — в общих списках сообщений, внутри темы она известна клиенту
            'topic' => $this->whenLoaded('topic', fn () => [
                'id'       => $this->topic->id,
                'forum_id' => $this->topic->forum_id,
                'title'    => e($this->topic->title),
            ]),
            'user' => AuthorResource::make($this->user),
            // Устарели, оставлены для старых клиентов — данные есть в user
            'login'  => $this->user->login,
            'name'   => $this->user->getName(),
            'text'   => $text,
            'rating' => $this->rating,
            'vote'   => [
                'type'  => Post::$morphName,
                'id'    => $this->id,
                'value' => $this->getAttribute('vote'),
                'own'   => $this->user_id === auth()->id(),
            ],
            'files' => FileResource::collection(
                // Без картинок из блока, скрытого от гостя: из текста их уже нет
                $this->files->reject(fn (File $file) => str_contains($this->text, $file->path) && ! str_contains($text, $file->path))->values()
            ),
            'updated_at' => dateFixed($this->updated_at, 'c', true),
            'created_at' => dateFixed($this->created_at, 'c', true),
        ];
    }
}
