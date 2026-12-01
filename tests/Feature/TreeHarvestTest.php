<?php

namespace Tests\Feature;

use App\Enums\TreeStatus;
use App\Models\Seed;
use App\Models\Tree;
use App\Models\User;
use Database\Seeders\SeedSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TreeHarvestTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Tree $tree;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SeedSeeder::class);

        $this->user = User::factory()->create();
        $this->tree = $this->user->trees()->create([
            'seed_id' => Seed::where('seed_name', 'Semilla básica')->value('id'),
        ]);

        Sanctum::actingAs($this->user);
    }

    public function test_mature_tree_can_be_harvested_and_credits_coins(): void
    {
        $this->tree->forceFill(['status' => TreeStatus::mature])->save();

        $this->postJson("/api/trees/{$this->tree->id}/harvest")
            ->assertOk()
            ->assertJsonPath('coins_earned', 10)
            ->assertJsonPath('coins', 10)
            ->assertJsonPath('tree.status', 'HARVESTED');

        $this->assertSame(10, $this->user->fresh()->coins);
        $this->assertNotNull($this->tree->fresh()->harvested_at);
    }

    public function test_harvesting_twice_credits_coins_only_once(): void
    {
        $this->tree->forceFill(['status' => TreeStatus::mature])->save();

        $this->postJson("/api/trees/{$this->tree->id}/harvest")->assertOk();
        $this->postJson("/api/trees/{$this->tree->id}/harvest")->assertStatus(422);

        $this->assertSame(10, $this->user->fresh()->coins);
    }

    public function test_active_tree_cannot_be_harvested(): void
    {
        $this->postJson("/api/trees/{$this->tree->id}/harvest")->assertStatus(422);

        $this->assertSame(0, $this->user->fresh()->coins);
    }

    public function test_user_cannot_harvest_another_users_tree(): void
    {
        $owner = User::factory()->create();
        $foreignTree = $owner->trees()->create(['seed_id' => $this->tree->seed_id]);
        $foreignTree->forceFill(['status' => TreeStatus::mature])->save();

        $this->postJson("/api/trees/{$foreignTree->id}/harvest")->assertNotFound();

        $this->assertSame(TreeStatus::mature, $foreignTree->fresh()->status);
    }
}