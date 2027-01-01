<?php

namespace Modules\Load\Tests\Feature;

use App\Models\Comment;
use App\Models\File;
use App\Models\Flood;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Modules\Load\Models\Down;
use Modules\Load\Models\Load;
use Tests\ModuleTestCase;

class LoadFormTest extends ModuleTestCase
{
    protected string $moduleName = 'Load';

    private User $user;

    private Load $category;

    protected function setUp(): void
    {
        parent::setUp();

        Relation::morphMap([Down::$morphName => Down::class]);

        $this->overrideSetting('downupload', 1);
        $this->overrideSetting('down_title_min', 5);
        $this->overrideSetting('down_title_max', 50);
        $this->overrideSetting('down_text_min', 10);
        $this->overrideSetting('down_text_max', 1000);
        $this->overrideSetting('down_moderation', 1);
        $this->overrideSetting('down_link_min', 5);
        $this->overrideSetting('down_link_max', 100);
        $this->overrideSetting('down_allow_links', 1);
        $this->overrideSetting('down_category_min', 3);
        $this->overrideSetting('down_category_max', 50);
        $this->overrideSetting('maxfiles', 5);
        $this->overrideSetting('floodstime', 0);

        $this->user = User::factory()->create(['apikey' => Str::random(32)]);
        $this->category = Load::factory()->create(['parent_id' => 0, 'name' => 'Программы', 'sort' => 1]);
    }

    public function testFilesOfVerifiedDownAreLockedForAuthor(): void
    {
        $down = $this->createDown(['active' => 1]);
        $file = $this->file($down->id);
        $payload = ['type' => Down::$morphName, 'id' => $file->id];

        $this->actingAs($this->user)->postJson('/ajax/file/delete', $payload)->assertForbidden();
        $this->postJson('/ajax/file/upload', ['id' => $down->id, 'file' => UploadedFile::fake()->create('new.zip', 1)] + $payload)->assertForbidden();

        $down->update(['active' => 0]);
        $this->postJson('/ajax/file/delete', $payload)->assertOk();
    }

    public function testCommentsOfHiddenDownAreNotListed(): void
    {
        $down = $this->createDown(['active' => 1]);
        Comment::factory()->create(['relate_type' => Down::$morphName, 'relate_id' => $down->id, 'user_id' => $this->user->id, 'text' => 'Комментарий снятой']);
        $this->actingAs($this->user);

        foreach (['downs.new-comments', 'downs.active-comments'] as $route) {
            $down->update(['active' => 1]);
            $this->get(route($route))->assertOk()->assertSee('Комментарий снятой');

            $down->update(['active' => 0]);
            $this->get(route($route))->assertOk()->assertDontSee('Комментарий снятой');
        }
    }

    public function testDownIsCreatedWithPendingFile(): void
    {
        $file = $this->file(0);

        $this->actingAs($this->user)
            ->get('/downs/create?category=' . $this->category->id)
            ->assertOk()
            ->assertSee('name="category_id"', false);

        $this->actingAs($this->user)
            ->post('/downs/create', $this->payload())
            ->assertSessionHas('success');

        $down = Down::query()->where('title', 'Архив с обоями')->firstOrFail();

        $this->assertFalse((bool) $down->active);
        $this->assertSame($down->id, $file->fresh()->relate_id);
    }

    public function testDownNeedsFileOrLink(): void
    {
        $this->actingAs($this->user)
            ->post('/downs/create', $this->payload())
            ->assertSessionHasErrors('files');

        $this->assertDatabaseCount('downs', 0);
    }

    public function testLinksAreIgnoredWhenDisabled(): void
    {
        $this->overrideSetting('down_allow_links', 0);
        $this->file(0);

        // Раньше при создании ссылки сохранялись и при выключенной настройке
        $this->actingAs($this->user)
            ->post('/downs/create', ['links' => ['https://example.com/file.zip']] + $this->payload())
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('downs', ['title' => 'Архив с обоями', 'links' => null]);
    }

    public function testFormErrorsAreShownUnderTheirField(): void
    {
        $this->category->update(['closed' => 1]);
        Down::factory()->create([
            'category_id' => $this->category->id,
            'title'       => 'Архив с обоями',
            'text'        => 'Описание чужого архива',
            'user_id'     => User::factory()->create()->id,
            'active'      => 1,
            'created_at'  => now(),
        ]);

        $this->actingAs($this->user)
            ->post('/downs/create', ['text' => '<p><b>Коротко</b></p>', 'links' => ['не ссылка']] + $this->payload())
            ->assertSessionHasErrors(['category_id', 'title', 'text', 'links.0']);
    }

    public function testFloodIsShownUnderTitle(): void
    {
        $this->overrideSetting('floodstime', 60);

        $this->file(0);
        $this->actingAs($this->user)->post('/downs/create', $this->payload())->assertSessionHasNoErrors();

        $this->file(0);
        $this->actingAs($this->user)
            ->post('/downs/create', ['title' => 'Другой архив'] + $this->payload())
            ->assertSessionHasErrors(['title' => __('validator.flood', ['sec' => app(Flood::class)->getPeriod()])]);
    }

    public function testClosedUploadIsRefusedBeforeFieldErrors(): void
    {
        $this->overrideSetting('downupload', 0);

        // Раньше пользователь сначала исправлял ошибки полей и только потом узнавал, что приём закрыт
        $this->actingAs($this->user)
            ->post('/downs/create', ['title' => ''] + $this->payload())
            ->assertForbidden()
            ->assertSee(__('load::loads.down_closed'));

        $this->assertDatabaseCount('downs', 0);
    }

    public function testGuestCannotUpload(): void
    {
        $this->get('/downs/create')->assertForbidden();
        $this->post('/downs/create', $this->payload())->assertForbidden();
    }

    public function testOwnDownIsEdited(): void
    {
        $down = $this->createDown();
        $this->file($down->id);

        $this->actingAs($this->user)
            ->get('/downs/' . $down->id . '/edit')
            ->assertOk();

        $this->actingAs($this->user)
            ->post('/downs/' . $down->id . '/edit', ['title' => 'Новые обои'] + $this->payload())
            ->assertRedirect(route('downs.view', ['id' => $down->id]));

        $this->assertSame('Новые обои', $down->fresh()->title);
    }

    public function testUnknownCategoryIsFormError(): void
    {
        $down = $this->createDown();
        $this->file($down->id);

        // Раньше несуществующий раздел при правке ронял страницу с 500
        $this->actingAs($this->user)
            ->post('/downs/' . $down->id . '/edit', ['category_id' => 999999] + $this->payload())
            ->assertSessionHasErrors('category_id');
    }

    public function testDownStaysInItsClosedCategory(): void
    {
        $down = $this->createDown();
        $this->file($down->id);
        $this->category->update(['closed' => 1]);

        $this->actingAs($this->user)
            ->post('/downs/' . $down->id . '/edit', ['title' => 'Новые обои'] + $this->payload())
            ->assertSessionHasNoErrors();

        $this->assertSame('Новые обои', $down->fresh()->title);
    }

    public function testUnverifiedDownIsShownOnlyToAuthorAndAdmins(): void
    {
        $down = $this->createDown();
        $hidden = __('load::loads.down_not_verified');

        // Раньше гость видел непроверенную загрузку, хотя вошедший пользователь — нет
        $this->get('/downs/' . $down->id)->assertSee($hidden)->assertDontSee('Описание архива с обоями');

        $this->actingAs(User::factory()->create())
            ->get('/downs/' . $down->id)
            ->assertSee($hidden);

        $this->actingAs($this->user)
            ->get('/downs/' . $down->id)
            ->assertSee('Описание архива с обоями');

        $this->actingAs(User::factory()->create(['level' => User::ADMIN]))
            ->get('/downs/' . $down->id)
            ->assertSee('Описание архива с обоями');
    }

    public function testAuthorDownloadsOwnUnverifiedDown(): void
    {
        $down = $this->createDown(['links' => ['https://example.com/wallpapers.zip']]);
        $url = route('downs.download-link', ['id' => $down->id, 'lid' => 0]);

        // Страница показывала автору кнопку «Скачать», а ссылка отвечала 403
        $this->actingAs($this->user)->get($url)->assertRedirect('https://example.com/wallpapers.zip');
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    }

    public function testGuestIsSentToLoginToDownload(): void
    {
        $this->overrideSetting('down_guest_download', 0);

        $down = $this->createDown(['active' => 1, 'links' => ['https://example.com/wallpapers.zip']]);
        $file = $this->file($down->id);

        // Прямая ссылка на скачивание ведёт на вход, адрес запоминается для возврата
        $this->get(route('downs.download', ['id' => $down->id, 'fid' => $file->id]))
            ->assertRedirect(route('login'));
        $this->get(route('downs.download-link', ['id' => $down->id, 'lid' => 0]))
            ->assertRedirect(route('login'))
            ->assertSessionHas('url.intended', route('downs.download-link', ['id' => $down->id, 'lid' => 0]));

        $this->get('/downs/' . $down->id)
            ->assertSee(__('load::loads.download_login', ['url' => route('login')]), false);
    }

    public function testVerifiedDownIsNotEdited(): void
    {
        $down = $this->createDown(['active' => 1]);

        $this->actingAs($this->user)
            ->post('/downs/' . $down->id . '/edit', ['title' => 'Новые обои'] + $this->payload())
            ->assertForbidden()
            ->assertSee(__('load::loads.down_verified'));

        $this->assertSame('Архив с обоями', $down->fresh()->title);
    }

    public function testDownIsPublishedAtOnceWithoutModeration(): void
    {
        $this->overrideSetting('down_moderation', 0);
        $this->overrideSetting('down_point', 5);
        $this->overrideSetting('down_money', 500);
        $this->user->update(['point' => 10, 'money' => 100, 'timebonus' => now()]);
        $admin = User::factory()->create(['level' => User::ADMIN]);
        $this->file(0);

        $this->actingAs($this->user)->post('/downs/create', $this->payload())->assertSessionHas('success');

        $down = Down::query()->where('title', 'Архив с обоями')->firstOrFail();
        $this->assertTrue($down->active);
        $this->assertSame(1, $this->category->refresh()->count_downs);
        $this->assertSame([15, 600], [$this->user->refresh()->point, $this->user->money]);
        $this->assertSame(0, $admin->getCountNewMessages());

        // Автор правит и опубликованную, счётчики разделов идут за ней
        $other = Load::factory()->create(['parent_id' => 0, 'name' => 'Игры', 'sort' => 2]);
        $edit = route('downs.edit', ['id' => $down->id]);
        $this->get('/downs/' . $down->id)->assertOk()->assertSee($edit);
        $this->get($edit)->assertOk()->assertDontSee(__('load::loads.pending_down1'));
        $this->post($edit, ['category_id' => $other->id] + $this->payload())->assertSessionHasNoErrors();

        $this->assertTrue($down->refresh()->active);
        $this->assertSame([0, 1], [$this->category->refresh()->count_downs, $other->refresh()->count_downs]);
    }

    public function testUnpublishedDownStaysHiddenWithoutModeration(): void
    {
        $this->overrideSetting('down_moderation', 0);
        $down = $this->createDown(['active' => 0]);
        $this->file($down->id);

        $this->actingAs($this->user)
            ->post('/downs/' . $down->id . '/edit', $this->payload())
            ->assertSessionHasNoErrors();

        $this->assertFalse($down->refresh()->active);
    }

    public function testModerationStaysOnlyWhereDownsExist(): void
    {
        $migration = require base_path('modules/Load/database/migrations/2027_01_01_000005_insert_down_moderation_setting.php');
        $value = static fn (): string => (string) Setting::query()->where('name', 'down_moderation')->value('value');

        $migration->down();
        $migration->up();
        $this->assertSame('0', $value());

        $this->createDown();
        $migration->down();
        $migration->up();
        $this->assertSame('1', $value());
    }

    public function testAdminEditsDown(): void
    {
        $down = $this->createDown(['active' => 1]);
        $this->file($down->id);
        $this->category->increment('count_downs');
        $other = Load::factory()->create(['parent_id' => 0, 'name' => 'Игры', 'sort' => 2]);

        $this->actingAs(User::factory()->create(['level' => User::ADMIN]))
            ->post('/admin/downs/' . $down->id . '/edit', ['category_id' => $other->id] + $this->payload())
            ->assertRedirect(route('admin.downs.edit', ['id' => $down->id]));

        $this->assertSame($other->id, $down->fresh()->category_id);
        $this->assertSame(0, $this->category->fresh()->count_downs);
        $this->assertSame(1, $other->fresh()->count_downs);
    }

    public function testPublishWithoutAuthorRewardsNobody(): void
    {
        // Автора удалили, загрузка осталась: withDefault отдаёт пустую модель,
        // и increment на ней начислял награду всем пользователям сайта
        $this->overrideSetting('down_point', 5);
        $this->overrideSetting('down_money', 500);

        $down = $this->createDown();
        $bystander = User::factory()->create(['point' => 10, 'money' => 100]);
        User::query()->whereKey($this->user->id)->delete();

        $this->actingAs(User::factory()->create(['level' => User::ADMIN]))
            ->post('/admin/downs/' . $down->id . '/publish')
            ->assertRedirect(route('admin.downs.edit', ['id' => $down->id]));

        $this->assertTrue($down->fresh()->active);
        $this->assertSame(10, $bystander->fresh()->point);
        $this->assertSame(100, $bystander->fresh()->money);
    }

    public function testUnpublishTakesNoMoreThanAuthorHas(): void
    {
        // Награду автор мог уже потратить: снятие не уводит счёт в минус
        $this->overrideSetting('down_point', 5);
        $this->overrideSetting('down_money', 500);
        $this->user->update(['point' => 3, 'money' => 100]);

        $down = $this->createDown(['active' => 1]);
        $this->category->increment('count_downs');

        $this->actingAs(User::factory()->create(['level' => User::ADMIN]))
            ->post('/admin/downs/' . $down->id . '/publish');

        $this->assertFalse($down->fresh()->active);
        $this->assertSame(0, $this->user->fresh()->point);
        $this->assertSame(0, $this->user->fresh()->money);
    }

    public function testDeletingPublishedDownTakesReward(): void
    {
        $this->overrideSetting('down_point', 5);
        $this->overrideSetting('down_money', 500);
        $this->user->update(['point' => 20, 'money' => 700]);
        $boss = User::factory()->create(['level' => User::BOSS, 'point' => 20, 'money' => 700, 'timebonus' => now()]);
        $this->actingAs($boss);

        // За ждущую проверки награды не было, забирать нечего
        $pending = $this->createDown(['active' => 0]);
        $this->delete(route('admin.downs.delete', ['id' => $pending->id]))->assertSessionHas('success');
        $this->assertSame([20, 700], [$this->user->refresh()->point, $this->user->money]);

        $down = $this->createDown(['active' => 1]);
        $this->category->increment('count_downs');
        $this->delete(route('admin.downs.delete', ['id' => $down->id]))->assertSessionHas('success');
        $this->assertSame([15, 200], [$this->user->refresh()->point, $this->user->money]);

        // Своя загрузка администрации публикуется без награды
        $own = $this->createDown(['active' => 1, 'user_id' => $boss->id]);
        $this->category->increment('count_downs');
        $this->delete(route('admin.downs.delete', ['id' => $own->id]))->assertSessionHas('success');
        $this->assertSame([20, 700], [$boss->refresh()->point, $boss->money]);
    }

    public function testAdminMovesDownToClosedCategory(): void
    {
        $down = $this->createDown(['active' => 1]);
        $this->file($down->id);
        $archive = Load::factory()->create(['name' => 'Архив', 'closed' => 1]);

        // Пользователь в закрытый раздел не переносит, администратор — да, как и до перевода на FormRequest
        $this->actingAs(User::factory()->create(['level' => User::ADMIN]))
            ->post('/admin/downs/' . $down->id . '/edit', ['category_id' => $archive->id] + $this->payload())
            ->assertSessionHasNoErrors();

        $this->assertSame($archive->id, $down->fresh()->category_id);
    }

    public function testBossManagesCategories(): void
    {
        $boss = User::factory()->create(['level' => User::BOSS]);

        $this->actingAs(User::factory()->create(['level' => User::ADMIN]))
            ->post('/admin/loads/create', ['name' => 'Музыка'])
            ->assertForbidden();

        // Ошибка имени раньше уходила под ключ title, а поле называется name
        $this->actingAs($boss)
            ->post('/admin/loads/create', ['name' => 'Ок'])
            ->assertSessionHasErrors('name');

        $this->actingAs($boss)
            ->post('/admin/loads/' . $this->category->id . '/edit', ['name' => 'Программы', 'parent' => $this->category->id])
            ->assertSessionHasErrors('parent');

        $this->actingAs($boss)
            ->post('/admin/loads/' . $this->category->id . '/edit', ['name' => 'Софт', 'parent' => 0, 'closed' => 1])
            ->assertRedirect(route('admin.loads.index'));

        $this->assertSame('Софт', $this->category->fresh()->name);

        $this->createDown();

        $this->actingAs($boss)
            ->delete('/admin/loads/' . $this->category->id . '/delete')
            ->assertSessionHasErrors();

        $this->assertNotNull($this->category->fresh());
    }

    public function testCategoryCannotMoveIntoOwnBranchOrMissingParent(): void
    {
        $boss = User::factory()->create(['level' => User::BOSS]);
        $child = Load::factory()->create(['parent_id' => $this->category->id, 'name' => 'Утилиты']);

        foreach ([$child->id, 999999] as $parent) {
            $this->actingAs($boss)
                ->post('/admin/loads/' . $this->category->id . '/edit', ['name' => 'Программы', 'parent' => $parent])
                ->assertSessionHasErrors('parent');
        }

        $this->assertSame(0, (int) $this->category->fresh()->parent_id);
    }

    public function testCategoryEditFormKeepsClosedParentAndBlocksOwnBranch(): void
    {
        $boss = User::factory()->create(['level' => User::BOSS]);
        $closed = Load::factory()->create(['parent_id' => 0, 'name' => 'Архив', 'closed' => true]);
        $this->category->update(['parent_id' => $closed->id]);
        $child = Load::factory()->create(['parent_id' => $this->category->id, 'name' => 'Утилиты']);

        $this->actingAs($boss)
            ->get('/admin/loads/' . $this->category->id . '/edit')
            ->assertOk()
            ->assertSee('<option value="' . $closed->id . '" selected>', false)
            ->assertSee('<option value="' . $this->category->id . '" disabled>', false)
            ->assertSee('<option value="' . $child->id . '" disabled>', false);
    }

    public function testOnlyBossDeletesDown(): void
    {
        $down = $this->createDown();

        // Раньше удалить загрузку мог любой администратор
        $this->actingAs(User::factory()->create(['level' => User::ADMIN]))
            ->delete('/admin/downs/delete/' . $down->id)
            ->assertForbidden();

        $this->assertNotNull($down->fresh());

        $this->actingAs(User::factory()->create(['level' => User::BOSS]))
            ->delete('/admin/downs/delete/' . $down->id)
            ->assertRedirect();

        $this->assertNull($down->fresh());
    }

    public function testDownWithoutActiveIsNotSearchable(): void
    {
        // В миграции active по умолчанию false: такая загрузка ждёт проверки и в поиск не идёт
        $down = Down::factory()->create();

        $this->assertDatabaseMissing('search', ['relate_type' => Down::$morphName, 'relate_id' => $down->id]);
    }

    public function testSingleFileWithoutBracketsIsFormError(): void
    {
        // Раньше один файл без [] ронял запрос с 500
        $this->postJson('/api/downs', ['files' => UploadedFile::fake()->create('one.zip', 10)] + $this->payload(), ['Authorization' => 'Bearer ' . $this->user->apikey])
            ->assertStatus(422)
            ->assertJsonValidationErrors('files');
    }

    public function testApiIgnoresLinksWhenDisabled(): void
    {
        $this->overrideSetting('down_allow_links', 0);
        $this->file(0);

        $this->postJson('/api/downs', ['links' => ['https://example.com/file.zip']] + $this->payload(), ['Authorization' => 'Bearer ' . $this->user->apikey])
            ->assertStatus(201);

        $this->assertDatabaseHas('downs', ['title' => 'Архив с обоями', 'links' => null]);
    }

    private function payload(): array
    {
        return [
            'category_id' => $this->category->id,
            'title'       => 'Архив с обоями',
            'text'        => '<p>Описание архива с обоями</p>',
        ];
    }

    private function file(int $relateId): File
    {
        return File::factory()->create([
            'relate_id'   => $relateId,
            'relate_type' => Down::$morphName,
            'path'        => '/uploads/files/wallpapers.zip',
            'name'        => 'wallpapers.zip',
            'size'        => 4096,
            'extension'   => 'zip',
            'mime_type'   => 'application/zip',
            'user_id'     => $this->user->id,
        ]);
    }

    private function createDown(array $attributes = []): Down
    {
        return Down::factory()->create($attributes + [
            'category_id' => $this->category->id,
            'title'       => 'Архив с обоями',
            'text'        => 'Описание архива с обоями',
            'user_id'     => $this->user->id,
            'active'      => 0,
            'created_at'  => now(),
        ]);
    }
}
