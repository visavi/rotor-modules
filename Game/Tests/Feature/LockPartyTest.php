<?php

namespace Modules\Game\Tests\Feature;

use App\Models\User;
use Modules\Game\Models\GameParty;
use Tests\ModuleTestCase;

class LockPartyTest extends ModuleTestCase
{
    protected string $moduleName = 'Game';

    public function testFinishedPartyIsNotRestoredFromStaleSession(): void
    {
        $user = User::factory()->create(['money' => 1000]);
        $this->actingAs($user)->post('/games/miner/bet', ['bet' => 100, 'mines' => 3]);

        $miner = session('miner');
        $safe = array_values(array_diff(range(0, 24), $miner['field']))[0];
        $this->post('/games/miner/go', ['cell' => $safe]);
        $stale = session('miner');

        $this->post('/games/miner/cash');
        $money = $user->fresh()->money;
        $this->assertGreaterThan(900, $money);

        // Параллельная страница записала в сессию партию до выплаты
        $this->withSession(['miner' => $stale])->post('/games/miner/cash');

        $this->assertDatabaseHas('users', ['id' => $user->id, 'money' => $money]);
        $this->assertSame('won', GameParty::query()->where('user_id', $user->id)->firstOrFail()->data['miner']['status']);
    }
}
