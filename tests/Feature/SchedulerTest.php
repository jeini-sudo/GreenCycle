<?php

namespace Tests\Feature;

use App\Enums\TreeStatus;
use App\Http\Controllers\Api\V1\CareController;
use App\Http\Controllers\Api\V1\DecayController;
use App\Models\Effect;
use App\Models\Seed;
use App\Models\ShopItem;
use App\Models\Tree;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchedulerTest extends TestCase
{
    use RefreshDatabase;

    private Tree $tree;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->freezeTime();

        $user = User::factory()->create();

        $seed = Seed::where('is_special', false)->firstOrFail();

        $this->tree = $user->trees()->create([
            'seed_id' => $seed->id,
        ]);
    }

    private function createWateringEffect(): Effect
    {
        $item = ShopItem::where('name', 'Riego automático')
            ->firstOrFail();

        return $this->tree->effects()->create([
            'shop_item_id' => $item->id,
            'type' => 'automatic_watering',
            'started_at' => now(),
            'expires_at' => now()->addHours(6),
            'status' => true,
        ]);
    }

    public function test_scheduler_applies_pending_decay(): void
    {
        $this->tree->forceFill([
            'last_care_at' => now()->subHours(48),
        ])->save();

        app(DecayController::class)->processDecay();

        $this->assertEquals(60, $this->tree->fresh()->health);
    }

    public function test_scheduler_does_not_apply_decay_twice(): void
    {
        $this->tree->forceFill([
            'last_care_at' => now()->subHours(24),
        ])->save();

        app(DecayController::class)->processDecay();
        app(DecayController::class)->processDecay();

        $this->assertEquals(80, $this->tree->fresh()->health);
    }

    public function test_automatic_watering_applies_care(): void
    {
        $this->createWateringEffect();

        $this->tree->forceFill(['health' => 60])->save();

        app(CareController::class)->processAutomaticWatering();

        $tree = $this->tree->fresh();

        $this->assertEquals(1, $tree->progress);
        $this->assertEquals(80, $tree->health);
        $this->assertNotNull($tree->last_care_at);

        $this->assertEquals(
            now()->addHour()->timestamp,
            $tree->next_care_at->timestamp
        );
    }

    public function test_automatic_watering_does_not_apply_care_twice(): void
    {
        $this->createWateringEffect();

        app(CareController::class)->processAutomaticWatering();
        app(CareController::class)->processAutomaticWatering();

        $this->assertEquals(1, $this->tree->fresh()->progress);
    }

    public function test_automatic_watering_respects_hourly_cooldown(): void
    {
        $this->createWateringEffect();

        app(CareController::class)->processAutomaticWatering();

        $this->travel(59)->minutes();

        app(CareController::class)->processAutomaticWatering();

        $this->assertEquals(1, $this->tree->fresh()->progress);

        $this->travel(1)->minutes();

        app(CareController::class)->processAutomaticWatering();

        $this->assertEquals(2, $this->tree->fresh()->progress);
    }

    public function test_expired_watering_does_not_apply_care(): void
    {
        $this->createWateringEffect();

        $this->travel(6)->hours();

        app(CareController::class)->processAutomaticWatering();

        $this->assertEquals(0, $this->tree->fresh()->progress);
    }

    public function test_disabled_watering_does_not_apply_care(): void
    {
        $effect = $this->createWateringEffect();

        $effect->update(['status' => false]);

        app(CareController::class)->processAutomaticWatering();

        $this->assertEquals(0, $this->tree->fresh()->progress);
    }

    public function test_watering_does_not_revive_dead_tree(): void
    {
        $this->createWateringEffect();

        $this->tree->forceFill([
            'status' => TreeStatus::Dead,
            'health' => 0,
        ])->save();

        app(CareController::class)->processAutomaticWatering();

        $this->assertEquals(0, $this->tree->fresh()->health);
        $this->assertEquals(0, $this->tree->fresh()->progress);
    }

    public function test_automatic_watering_can_mature_tree(): void
    {
        $effect = $this->createWateringEffect();

        $this->tree->forceFill([
            'level' => 9,
            'progress' => 4,
        ])->save();

        app(CareController::class)->processAutomaticWatering();

        $tree = $this->tree->fresh();

        $this->assertEquals(10, $tree->level);
        $this->assertEquals(0, $tree->progress);
        $this->assertSame(TreeStatus::Mature, $tree->status);
        $this->assertFalse($effect->fresh()->status);
    }

    public function test_scheduled_command_executes_tree_maintenance(): void
    {
        $this->tree->forceFill([
            'last_care_at' => now()->subHours(24),
        ])->save();

        $this->artisan('schedule:run')
            ->assertExitCode(0);

        $this->assertEquals(80, $this->tree->fresh()->health);
    }
}
