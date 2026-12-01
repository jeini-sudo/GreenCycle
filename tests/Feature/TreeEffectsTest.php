<?php

namespace Tests\Feature;

use App\Enums\TreeStatus;
use App\Http\Controllers\Api\V1\DecayController;
use App\Models\Effect;
use App\Models\Seed;
use App\Models\ShopItem;
use App\Models\Tree;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TreeEffectsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Tree $tree;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->freezeTime();

        $this->user = User::factory()->create();

        $seed = Seed::where('is_special', false)->firstOrFail();

        $this->tree = $this->user->trees()->create([
            'seed_id' => $seed->id,
        ]);

        Sanctum::actingAs($this->user);
    }

    private function createAccelerator(): Effect
    {
        $item = ShopItem::where('name', 'Acelerador')
            ->firstOrFail();

        return $this->tree->effects()->create([
            'shop_item_id' => $item->id,
            'type' => 'accelerator',
            'started_at' => now(),
            'expires_at' => now()->addHours(2),
            'status' => true,
        ]);
    }

    public function test_accelerator_reduces_cooldown_to_thirty_minutes(): void
    {
        $this->createAccelerator();

        $this->postJson("/api/trees/{$this->tree->id}/care")
            ->assertOk();

        $this->assertEquals(
            now()->addMinutes(30)->timestamp,
            $this->tree->fresh()->next_care_at->timestamp
        );
    }

    public function test_accelerated_tree_still_respects_cooldown(): void
    {
        $this->createAccelerator();

        $url = "/api/trees/{$this->tree->id}/care";

        $this->postJson($url)->assertOk();

        $this->travel(29)->minutes();

        $this->postJson($url)->assertConflict();

        $this->assertEquals(1, $this->tree->fresh()->progress);

        $this->travel(1)->minutes();

        $this->postJson($url)->assertOk();

        $this->assertEquals(2, $this->tree->fresh()->progress);
    }

    public function test_expired_accelerator_does_not_reduce_cooldown(): void
    {
        $this->createAccelerator();

        $this->travel(121)->minutes();

        $this->postJson("/api/trees/{$this->tree->id}/care")
            ->assertOk();

        $this->assertEquals(
            now()->addHour()->timestamp,
            $this->tree->fresh()->next_care_at->timestamp
        );
    }

    public function test_active_effect_is_visible_in_inventory(): void
    {
        $effect = $this->createAccelerator();

        $this->getJson('/api/inventory')
            ->assertOk()
            ->assertJsonCount(1, 'active_effects')
            ->assertJsonPath('active_effects.0.id', $effect->id);
    }

    public function test_expired_effect_is_not_listed(): void
    {
        $this->createAccelerator();

        $this->travel(121)->minutes();

        $this->getJson('/api/inventory')
            ->assertOk()
            ->assertJsonCount(0, 'active_effects');
    }

    public function test_effect_is_disabled_when_tree_matures(): void
    {
        $effect = $this->createAccelerator();

        $this->tree->forceFill([
            'level' => 9,
            'progress' => 4,
        ])->save();

        $this->postJson("/api/trees/{$this->tree->id}/care")
            ->assertOk();

        $this->assertSame(
            TreeStatus::Mature,
            $this->tree->fresh()->status
        );

        $this->assertFalse($effect->fresh()->status);
    }

    public function test_effect_is_disabled_when_tree_dies(): void
    {
        $effect = $this->createAccelerator();

        $this->tree->forceFill([
            'health' => 20,
            'last_care_at' => now()->subHours(24),
        ])->save();

        app(DecayController::class)->applyDecay($this->tree);

        $this->assertSame(
            TreeStatus::Dead,
            $this->tree->fresh()->status
        );

        $this->assertFalse($effect->fresh()->status);
    }

    public function test_effect_is_disabled_when_tree_is_harvested(): void
    {
        $effect = $this->createAccelerator();

        $this->tree->forceFill([
            'level' => 10,
            'status' => TreeStatus::Mature,
        ])->save();

        $this->postJson("/api/trees/{$this->tree->id}/harvest")
            ->assertOk();

        $this->assertFalse($effect->fresh()->status);
    }

    public function test_tree_show_applies_pending_decay(): void
    {
        $this->tree->forceFill([
            'last_care_at' => now()->subHours(24),
        ])->save();

        $this->getJson("/api/trees/{$this->tree->id}")
            ->assertOk()
            ->assertJsonPath('data.health', 80);

        $this->assertEquals(80, $this->tree->fresh()->health);
    }

    public function test_tree_index_applies_pending_decay(): void
    {
        $this->tree->forceFill([
            'last_care_at' => now()->subHours(48),
        ])->save();

        $this->getJson('/api/trees')
            ->assertOk()
            ->assertJsonPath('data.0.health', 60);

        $this->assertEquals(60, $this->tree->fresh()->health);
    }
}
