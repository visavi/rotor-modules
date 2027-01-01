<?php

namespace Modules\Photo\Tests\Feature;

use App\Http\Resources\FeedResource;
use App\Http\Resources\SearchResource;
use App\Models\File;
use App\Models\Search;
use App\Models\User;
use App\Services\AdultService;
use App\Services\FeedService;
use App\Support\Registry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Modules\HomeBuilder\Support\Entry;
use Modules\Photo\Models\Photo;
use Tests\ModuleTestCase;

class PhotoAdultTest extends ModuleTestCase
{
    protected string $moduleName = 'Photo';

    private User $author;

    private Photo $photo;

    protected function setUp(): void
    {
        parent::setUp();

        Relation::morphMap([Photo::$morphName => Photo::class]);
        Registry::feed(Photo::class, (require base_path('modules/Photo/module.php'))['models'][Photo::class]['feed']);
        Registry::ratingType(Photo::$morphName);

        $this->overrideSetting('adult_content', AdultService::ALL);
        $this->overrideSetting('photos_create', 1);
        $this->overrideSetting('photo_title_min', 3);
        $this->overrideSetting('photo_title_max', 50);
        $this->overrideSetting('photo_text_min', 3);
        $this->overrideSetting('photo_text_max', 1000);
        $this->overrideSetting('fotolist', 10);
        $this->overrideSetting('floodstime', 0);

        $this->author = User::factory()->create();
        $this->photo = Photo::factory()->create([
            'user_id' => $this->author->id,
            'title'   => 'Взрослый снимок',
            'text'    => 'Секретное описание',
            'adult'   => true,
        ]);
        $this->file($this->photo->id, 'adult-secret.jpg');
    }

    public function testContentIsHiddenEverywhere(): void
    {
        foreach ([null, User::factory()->create()] as $user) {
            $user && $this->actingAs($user);

            $this->assertHidden($this->get($this->photo->getViewUrl())->assertOk()->assertSee(route('adult'))->getContent());
            $this->assertHidden($this->get(route('photos.index'))->assertOk()->getContent());
            $this->assertHidden($this->get('/api/photos/' . $this->photo->id)->assertOk()->assertJsonPath('data.adult_hidden', true)->getContent());
            $this->assertHidden($this->get('/api/photos')->assertOk()->getContent());
            $this->assertHidden($this->feed());
            $this->assertHidden((string) json_encode(FeedResource::make($this->photo->load('user', 'files'))->resolve(), JSON_UNESCAPED_UNICODE));
            $this->assertHidden(view('photo::search/_photos', ['post' => $this->photo])->render());
        }

        // Альбомы открыты только вошедшим
        $this->assertHidden($this->get(route('photos.user-albums', ['user' => $this->author->login]))->assertOk()->getContent());
    }

    public function testSearchApiHidesText(): void
    {
        Registry::search(Photo::class, 'photo::search/_photos');
        $this->assertTrue(Search::query()->where('relate_type', Photo::$morphName)->exists());

        $search = Search::query()->where('relate_type', Photo::$morphName)->with('relate.user')->firstOrFail();
        $data = SearchResource::make($search)->resolve();

        $this->assertNull($data['text']);
        $this->assertTrue($data['adult_hidden']);
    }

    public function testContentOpensAfterConfirmation(): void
    {
        // Гость: cookie
        $guest = $this->withCookie(AdultService::COOKIE, '1');
        $guest->get($this->photo->getViewUrl())->assertOk()->assertSee('Секретное описание')->assertSee('adult-secret.jpg')->assertSee('18+');

        // Вошедший: cookie гостя на него не действует, нужна отметка в аккаунте
        $user = User::factory()->create();
        $this->actingAs($user)->get($this->photo->getViewUrl())->assertDontSee('Секретное описание');
        $this->post(route('adult'));
        $this->get($this->photo->getViewUrl())->assertSee('Секретное описание');
        $this->get(route('photos.index'))->assertSee('Секретное описание');
    }

    public function testApiOpensContentForConfirmedUser(): void
    {
        $user = User::factory()->create(['apikey' => Str::random(32), 'adult_at' => now()]);

        $this->getJson('/api/photos/' . $this->photo->id, ['Authorization' => 'Bearer ' . $user->apikey])
            ->assertOk()
            ->assertJsonPath('data.adult', true)
            ->assertJsonPath('data.adult_hidden', false)
            ->assertSee('adult-secret.jpg');
    }

    public function testHomepageEntryHidesContent(): void
    {
        if (! class_exists(Entry::class)) {
            $this->markTestSkipped('Нет модуля HomeBuilder');
        }

        $entry = Entry::from($this->photo->load('user', 'files'));
        $this->assertSame(['', null], [$entry->text, $entry->image]);

        $this->actingAs($this->author);
        $entry = Entry::from($this->photo);
        $this->assertSame('Секретное описание', $entry->text);
        $this->assertStringContainsString('adult-secret', (string) $entry->image);
    }

    public function testAuthorAndStaffSeeContent(): void
    {
        foreach ([$this->author, User::factory()->create(['level' => User::EDITOR])] as $user) {
            $this->actingAs($user)->get($this->photo->getViewUrl())->assertSee('Секретное описание')->assertDontSee(route('adult'));
        }
    }

    public function testMarkedPhotoIsOpenWhenDisabled(): void
    {
        $this->overrideSetting('adult_content', AdultService::DISABLED);

        // Ни заглушки, ни метки, как на сайте без 18+
        foreach ([$this->photo->getViewUrl(), route('photos.index')] as $url) {
            $this->get($url)->assertOk()->assertSee('Секретное описание')->assertSee('adult-secret.jpg')->assertDontSee(route('adult'))->assertDontSee('18+');
        }

        $this->getJson('/api/photos/' . $this->photo->id)->assertOk()->assertJsonPath('data.adult', false)->assertJsonPath('data.adult_hidden', false);

        // Правка без галочки отметку не теряет: после включения запись снова закрыта
        $this->actingAs($this->author)->get(route('photos.edit', ['id' => $this->photo->id]))->assertOk()->assertDontSee('name="adult"', false);
        $this->post(route('photos.edit', ['id' => $this->photo->id]), ['title' => 'Взрослый снимок', 'text' => 'Секретное описание'])->assertSessionHasNoErrors();
        auth()->logout();

        $this->overrideSetting('adult_content', AdultService::ALL);
        $this->assertHidden($this->get($this->photo->getViewUrl())->assertOk()->getContent());
    }

    public function testAuthorMarksNewPhoto(): void
    {
        $this->file(0, 'new.jpg');
        $this->actingAs($this->author)->get(route('photos.create'))->assertOk()->assertSee('name="adult"', false);
        $this->post(route('photos.create'), ['title' => 'Новый снимок', 'adult' => 1])->assertSessionHasNoErrors();

        $this->assertTrue(Photo::query()->where('title', 'Новый снимок')->firstOrFail()->adult);
    }

    public function testAuthorCannotRemoveMarkButStaffCan(): void
    {
        $data = ['title' => 'Взрослый снимок', 'text' => 'Секретное описание', 'adult' => 0];

        $this->actingAs($this->author)->get(route('photos.edit', ['id' => $this->photo->id]))->assertOk()->assertSee(__('main.adult_locked'));
        $this->post(route('photos.edit', ['id' => $this->photo->id]), $data)->assertSessionHasNoErrors();
        $this->assertTrue($this->photo->fresh()->adult);

        $this->actingAs(User::factory()->create(['level' => User::BOSS]));
        $this->get(route('admin.photos.edit', ['id' => $this->photo->id]))->assertOk()->assertDontSee(__('main.adult_locked'));
        $this->post(route('admin.photos.edit', ['id' => $this->photo->id]), $data)->assertSessionHasNoErrors();
        $this->assertFalse($this->photo->fresh()->adult);
    }

    public function testUnmarkedPhotoIsOpenForEveryone(): void
    {
        $this->photo->update(['adult' => false]);

        $this->get($this->photo->getViewUrl())->assertOk()->assertSee('Секретное описание')->assertDontSee(route('adult'))->assertDontSee('18+');
    }

    private function feed(): string
    {
        /** @var Model $post */
        $post = Photo::query()->with('user', 'files')->findOrFail($this->photo->id);

        return (new FeedService())->render(new Collection([$post]))->implode('');
    }

    private function file(int $relateId, string $name): File
    {
        return File::factory()->create([
            'relate_id'   => $relateId,
            'relate_type' => Photo::$morphName,
            'path'        => '/uploads/photos/' . $name,
            'name'        => $name,
            'size'        => 4,
            'extension'   => 'jpg',
            'mime_type'   => 'image/jpeg',
            'user_id'     => $this->author->id,
        ]);
    }

    private function assertHidden(string|false $content): void
    {
        // В json кириллица приходит кодами \uXXXX
        $content = (string) preg_replace_callback('/\\\\u([0-9a-f]{4})/i', static fn (array $m): string => mb_chr((int) hexdec($m[1])), (string) $content);

        $this->assertStringContainsString('Взрослый снимок', $content);
        $this->assertStringNotContainsString('adult-secret', $content);
        $this->assertStringNotContainsString('Секретное', $content);
    }
}
