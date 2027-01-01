<?php

declare(strict_types=1);

namespace Modules\Load\Services;

use App\Models\User;
use App\Services\AdultService;
use App\Services\FileService;
use Illuminate\Http\UploadedFile;
use Modules\Load\Http\Requests\DownRequest;
use Modules\Load\Models\Down;

/**
 * Создание и правка загрузки — общие для сайта и API
 */
class DownService
{
    public function __construct(private readonly FileService $files)
    {
    }

    /**
     * Создаёт загрузку: от администрации и без модерации она публикуется сразу,
     * иначе ждёт проверки, и администрация получает уведомление
     *
     * @param array<int, UploadedFile> $uploaded файлы из запроса
     */
    public function create(User $user, DownRequest $request, array $uploaded = []): Down
    {
        $isAdmin = isAdmin(User::ADMIN);

        $down = Down::query()->create([
            'category_id' => $request->category()->id,
            'title'       => $request->string('title')->value(),
            'text'        => $request->string('text')->value(),
            'user_id'     => $user->id,
            'active'      => $isAdmin || ! setting('down_moderation'),
            'links'       => $request->links(),
            ...$request->price(),
            ...AdultService::field($request),
        ]);

        // Файлы можно приложить к запросу или загрузить заранее — с relate_id = 0
        $this->files->attach($down, $uploaded);

        if ($down->active) {
            $down->category->increment('count_downs');

            // statLoads складывает count_downs разделов: событие модели сработало до счётчика
            clearCache('statLoads');

            // Та же награда, что при публикации модератором: снятие с публикации её забирает
            if (! $isAdmin) {
                $this->giveReward($user);
            }

            return $down;
        }

        $admins = User::query()->whereIn('level', [User::BOSS, User::ADMIN])->get();

        if ($admins->isNotEmpty()) {
            $text = textNotice('down_upload', [
                'url'   => route('admin.downs.edit', ['id' => $down->id], false),
                'title' => $down->title,
            ]);

            foreach ($admins as $admin) {
                $admin->sendMessage($user, $text, false);
            }
        }

        return $down;
    }

    /**
     * Сохраняет правку: опубликована ли загрузка, правка не меняет
     */
    public function update(Down $down, DownRequest $request): void
    {
        $oldCategory = $down->category;

        $down->update([
            'category_id' => $request->category()->id,
            'title'       => $request->string('title')->value(),
            'text'        => $request->string('text')->value(),
            'links'       => $request->links(),
            ...$request->price(),
            ...AdultService::field($request),
        ]);

        // Счётчик ведёт только опубликованные загрузки
        if ($down->active && $down->category_id !== $oldCategory->id) {
            $request->category()->increment('count_downs');
            $oldCategory->decrement('count_downs');

            // statLoads складывает count_downs разделов: событие модели сработало до счётчика
            clearCache('statLoads');
        }
    }

    /**
     * Награждает автора за опубликованную загрузку
     */
    public function giveReward(User $user): void
    {
        $user->increment('point', (int) setting('down_point'));
        $user->increment('money', (int) setting('down_money'));
    }

    /**
     * Забирает награду, но не больше остатка: автор мог её потратить
     */
    public function takeReward(User $user): void
    {
        $user->decrement('point', min((int) setting('down_point'), $user->point));
        $user->decrement('money', min((int) setting('down_money'), $user->money));
    }
}
