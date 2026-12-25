<?php

namespace Modules\NewYear\Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Modules\NewYear\Models\NewYearHat;
use Modules\NewYear\Support\NewYear;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\ModuleTestCase;

class NewYearSmokeTest extends ModuleTestCase
{
    protected string $moduleName = 'NewYear';

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-26 12:00:00');
        Cache::forget('new_year_hats');

        $this->overrideSetting('new_year_from', '20.12');
        $this->overrideSetting('new_year_to', '10.01');

        foreach (NewYear::EFFECTS as $effect) {
            $this->overrideSetting('new_year_' . $effect, 1);
        }
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Cache::forget('new_year_hats');

        parent::tearDown();
    }

    #[DataProvider('seasonProvider')]
    public function testSeason(string $now, string $from, string $to, bool $expected): void
    {
        CarbonImmutable::setTestNow($now);
        $this->overrideSetting('new_year_from', $from);
        $this->overrideSetting('new_year_to', $to);

        $this->assertSame($expected, NewYear::isSeason());
    }

    public static function seasonProvider(): array
    {
        return [
            'накануне'             => ['2026-12-19 23:59:59', '20.12', '10.01', false],
            'первый день'          => ['2026-12-20 00:00:00', '20.12', '10.01', true],
            'после полуночи'       => ['2027-01-01 00:00:00', '20.12', '10.01', true],
            'последний день'       => ['2027-01-10 23:59:59', '20.12', '10.01', true],
            'закончился'           => ['2027-01-11 00:00:00', '20.12', '10.01', false],
            'в пределах года'      => ['2027-01-05 12:00:00', '01.01', '10.01', true],
            'вне пределов года'    => ['2026-12-26 12:00:00', '01.01', '10.01', false],
            'дата с нулём в конце' => ['2026-10-20 12:00:00', '20.10', '10.01', true],
            'испорченная дата'     => ['2026-12-26 12:00:00', '40.12', '10.01', false],
        ];
    }

    public function testDecorationsAreShownOnlyInSeason(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('js-new-year-config')
            ->assertSee('data-new-year-toggle', false)
            ->assertSee('data-new-year-countdown', false);

        CarbonImmutable::setTestNow('2027-02-01 12:00:00');

        $this->get('/')->assertOk()
            ->assertDontSee('js-new-year-config')
            ->assertDontSee('data-new-year-toggle', false)
            ->assertDontSee('data-new-year-countdown', false);
    }

    public function testDisabledEffectsAreNotLoaded(): void
    {
        foreach (['snow', 'garland', 'fireworks', 'countdown'] as $effect) {
            $this->overrideSetting('new_year_' . $effect, 0);
        }

        $this->assertSame(['logo', 'avatars', 'snowdrift'], NewYear::effects());

        // Без анимации выключать нечего
        $this->get('/')->assertOk()
            ->assertSee('js-new-year-config')
            ->assertDontSee('data-new-year-toggle', false)
            ->assertDontSee('data-new-year-countdown', false);
    }

    public function testUserChoosesHat(): void
    {
        $user = User::factory()->create(['login' => 'SnowUser']);
        $data = ['themes' => 'default', 'timezone' => '0', 'language' => 'ru'];

        $this->actingAs($user)->get('/settings')->assertOk()->assertSee('name="new_year_hat"', false);

        $this->post('/settings', $data + ['new_year_hat' => 'elf'])->assertSessionHasNoErrors();
        $this->assertSame('elf', NewYearHat::of($user));
        $this->assertSame(['snowuser' => 'elf'], NewYearHat::byLogin());

        $this->post('/settings', $data + ['new_year_hat' => 'crown'])->assertSessionHasErrors('new_year_hat');
        $this->post('/settings', $data + ['new_year_hat' => ['none']])->assertSessionHasErrors('new_year_hat');

        // Без поля выбор остаётся
        $this->post('/settings', $data)->assertSessionHasNoErrors();
        $this->assertSame('elf', NewYearHat::of($user));

        // Обычная шапка строки не занимает
        $this->post('/settings', $data + ['new_year_hat' => 'santa'])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('new_year_hats', ['user_id' => $user->id]);
        $this->assertSame([], NewYearHat::byLogin());
    }

    public function testHatIsDeletedWithUser(): void
    {
        $user = User::factory()->create();
        NewYearHat::choose($user, 'none');

        $user->delete();

        $this->assertDatabaseMissing('new_year_hats', ['user_id' => $user->id]);
    }

    public function testBossSavesSettings(): void
    {
        $this->actingAs(User::factory()->create(['level' => User::BOSS]));

        $this->get('/admin/new-year-settings')->assertOk()->assertSee('sets[new_year_snow]');

        $this->post('/admin/new-year-settings', ['sets' => ['new_year_from' => '31.02', 'new_year_to' => '10.01']])
            ->assertSessionHasErrors('sets.new_year_from');

        $this->post('/admin/new-year-settings', ['sets' => ['new_year_from' => '15.12', 'new_year_to' => '14.01', 'new_year_snow' => '0']])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('settings', ['name' => 'new_year_from', 'value' => '15.12']);
        $this->assertDatabaseHas('settings', ['name' => 'new_year_snow', 'value' => '0']);
    }

    public function testAdminCannotOpenSettings(): void
    {
        $this->actingAs(User::factory()->create(['level' => User::ADMIN]));

        $this->get('/admin/new-year-settings')->assertForbidden();
    }
}
