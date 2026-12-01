<?php

namespace Tests\Feature;

use App\Enums\TreeStatus;
use App\Models\Seed;
use App\Models\Tree;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HarvestTest extends TestCase
{
    use RefreshDatabase;

    private function createTree(
        User $user,
        TreeStatus $status = TreeStatus::Mature,
        bool $special = false
    ): Tree {
        $seed = Seed::factory()->create([
            'is_special' => $special,
            'cares_per_level' => $special ? 3 : 5,
            'harvest_reward' => $special ? 7 : 10,
        ]);

        $tree = $user->trees()->create([
            'seed_id' => $seed->id,
        ]);

        $tree->forceFill([
            'status' => $status,
            'level' => $status === TreeStatus::Mature ? 10 : 0,
        ])->save();

        return $tree;
    }

    public function test_user_can_harvest_mature_tree(): void
    {
        $user = User::factory()->create(['coins' => 0]);

        Sanctum::actingAs($user);

        $tree = $this->createTree($user);

        $this->postJson("/api/trees/{$tree->id}/harvest")
            ->assertOk()
            ->assertJsonPath('coins_earned', 10)
            ->assertJsonPath('coins', 10);

        $this->assertSame(TreeStatus::Harvested, $tree->fresh()->status);
        $this->assertNotNull($tree->fresh()->harvested_at);
        $this->assertEquals(10, $user->fresh()->coins);
    }

    public function test_special_tree_rewards_seven_coins(): void
    {
        $user = User::factory()->create(['coins' => 0]);

        Sanctum::actingAs($user);

        $tree = $this->createTree($user, TreeStatus::Mature, true);

        $this->postJson("/api/trees/{$tree->id}/harvest")
            ->assertOk()
            ->assertJsonPath('coins_earned', 7);

        $this->assertEquals(7, $user->fresh()->coins);
    }

    public function test_active_tree_cannot_be_harvested(): void
    {
        $user = User::factory()->create(['coins' => 0]);

        Sanctum::actingAs($user);

        $tree = $this->createTree($user, TreeStatus::Active);

        $this->postJson("/api/trees/{$tree->id}/harvest")
            ->assertConflict();

        $this->assertEquals(0, $user->fresh()->coins);
        $this->assertSame(TreeStatus::Active, $tree->fresh()->status);
    }

    public function test_dead_tree_cannot_be_harvested(): void
    {
        $user = User::factory()->create(['coins' => 0]);

        Sanctum::actingAs($user);

        $tree = $this->createTree($user, TreeStatus::Dead);

        $this->postJson("/api/trees/{$tree->id}/harvest")
            ->assertConflict();

        $this->assertEquals(0, $user->fresh()->coins);
    }

    public function test_tree_cannot_be_harvested_twice(): void
    {
        $user = User::factory()->create(['coins' => 0]);

        Sanctum::actingAs($user);

        $tree = $this->createTree($user);

        $this->postJson("/api/trees/{$tree->id}/harvest")
            ->assertOk();

        $this->postJson("/api/trees/{$tree->id}/harvest")
            ->assertConflict();

        $this->assertEquals(10, $user->fresh()->coins);
    }

    public function test_user_cannot_harvest_another_users_tree(): void
    {
        $owner = User::factory()->create(['coins' => 0]);
        $attacker = User::factory()->create(['coins' => 0]);

        $tree = $this->createTree($owner);

        Sanctum::actingAs($attacker);

        $this->postJson("/api/trees/{$tree->id}/harvest")
            ->assertForbidden();

        $this->assertEquals(0, $owner->fresh()->coins);
        $this->assertEquals(0, $attacker->fresh()->coins);
        $this->assertSame(TreeStatus::Mature, $tree->fresh()->status);
    }

    public function test_unauthenticated_user_cannot_harvest(): void
    {
        $tree = $this->createTree(User::factory()->create());

        $this->postJson("/api/trees/{$tree->id}/harvest")
            ->assertUnauthorized();
    }
}
