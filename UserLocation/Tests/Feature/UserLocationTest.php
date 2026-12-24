<?php

namespace Modules\UserLocation\Tests\Feature;

use App\Models\User;
use App\Support\Hook;
use Illuminate\Support\Facades\Route;
use Modules\UserLocation\Models\UserLocation;
use Tests\ModuleTestCase;

class UserLocationTest extends ModuleTestCase
{
    protected string $moduleName = 'UserLocation';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        UserLocation::query()->delete();

        $this->user = User::factory()->create();
    }

    public function testMigrationCleansPrivateRows(): void
    {
        $private = $this->location(['path' => '/messages/talk/ivan', 'title' => 'Диалог с ivan']);
        $public = $this->location(['path' => '/forums?token=secret', 'user_id' => User::factory()->create()->id]);

        (require base_path('modules/UserLocation/database/migrations/2026_12_24_000000_strip_query_from_user_locations.php'))->up();

        $this->assertDatabaseHas('user_locations', ['id' => $private->id, 'path' => '/', 'title' => '—', 'ip' => '127.0.0.1']);
        $this->assertDatabaseHas('user_locations', ['id' => $public->id, 'path' => '/forums', 'title' => 'Форум']);
    }

    public function testHiddenPageAddressIsNotShown(): void
    {
        Route::middleware('web')->get('/hidden-draft', static function () {
            request()->attributes->set('hidden_page', true);

            return '<title>Черновик</title>';
        });

        $this->actingAs($this->user)->get('/hidden-draft')->assertOk();

        $this->assertDatabaseHas('user_locations', ['user_id' => $this->user->id, 'path' => '/', 'title' => '—']);
    }

    public function testVisitIsTracked(): void
    {
        $this->actingAs($this->user)->get('/locations')->assertOk();

        $location = UserLocation::query()->where('user_id', $this->user->id)->first();

        $this->assertNotNull($location);
        $this->assertSame('/locations', $location->path);
        $this->assertNotEmpty($location->title);
        $this->assertNotEmpty($location->ip);
    }

    public function testQueryStringIsKept(): void
    {
        $this->actingAs($this->user)->get('/locations?page=2')->assertOk();

        $this->assertSame('/locations?page=2', UserLocation::query()->value('path'));
    }

    public function testOnlyPageNumberIsKeptFromQuery(): void
    {
        $this->actingAs($this->user)->get('/locations?token=secret&page=2')->assertOk();

        $this->assertSame('/locations?page=2', UserLocation::query()->value('path'));
    }

    public function testPrivatePagesKeepPreviousAddress(): void
    {
        $this->location(['path' => '/forums', 'title' => 'Форум', 'ip' => '10.0.0.1']);
        $this->actingAs($this->user);

        // Запрос попадает в заголовок страницы поиска
        foreach (['/messages', '/search?query=secret'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/locations/none')->assertNotFound();

        // Адрес прежний, а IP для админки свежий
        $this->assertDatabaseCount('user_locations', 1);
        $this->assertDatabaseHas('user_locations', ['path' => '/forums', 'title' => 'Форум', 'ip' => getIp()]);
    }

    public function testOnlyOneRecordPerUser(): void
    {
        $this->actingAs($this->user)->get('/locations')->assertOk();
        $this->actingAs($this->user)->get('/locations?page=2')->assertOk();

        // На пользователя хранится только последняя страница
        $this->assertDatabaseCount('user_locations', 1);
        $this->assertSame('/locations?page=2', UserLocation::query()->value('path'));
    }

    public function testGuestIsNotTracked(): void
    {
        $this->get('/locations')->assertOk();

        $this->assertDatabaseCount('user_locations', 0);
    }

    public function testAdminPagesAreNotTracked(): void
    {
        $admin = User::factory()->create(['level' => User::BOSS]);

        $this->actingAs($admin)->get('/admin');

        $this->assertDatabaseCount('user_locations', 0);
    }

    public function testPageListsVisitors(): void
    {
        $this->location(['title' => 'Форум сайта']);

        $this->get('/locations')
            ->assertOk()
            ->assertSee('Форум сайта');
    }

    public function testAdminCardShowsLastPage(): void
    {
        $this->location(['title' => 'Форум сайта', 'ip' => '127.0.0.1']);

        // Карточку в админке рисует хук adminUserCard
        $html = Hook::call('adminUserCard', $this->user);

        $this->assertStringContainsString('Форум сайта', $html);
        $this->assertStringContainsString('127.0.0.1', $html);
    }

    public function testAdminCardIsEmptyWithoutVisits(): void
    {
        // В выводе остаётся только маркер самого хука, ссылки на страницу нет
        $this->assertStringNotContainsString('<a href', Hook::call('adminUserCard', $this->user));
    }

    private function location(array $attributes = []): UserLocation
    {
        return UserLocation::factory()->create([
            'user_id'    => $this->user->id,
            'path'       => '/forums',
            'title'      => 'Форум',
            'ip'         => '127.0.0.1',
            'brow'       => 'Chrome 120',
            'created_at' => now(),
            ...$attributes,
        ]);
    }
}
