<?php

namespace Tests\Feature;

use App\Models\Seed;
use App\Models\ShopItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SpecialTreeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Seed $specialSeed;

    private ShopItem $item;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        $this->user = User::factory()->create();

        $this->specialSeed = Seed::where('is_special', true)
            ->firstOrFail();

        $this->item = ShopItem::where('name', 'Semilla especial')
            ->firstOrFail();

        Sanctum::actingAs($this->user);
    }

    private function giveSeeds(int $quantity): void
    {
        $this->user->inventory()->create([
            'shop_item_id' => $this->item->id,
            'quantity' => $quantity,
        ]);
    }

    private function headers(): array
    {
        return [
            'Idempotency-Key' => (string) Str::uuid(),
        ];
    }

    public function test_special_tree_consumes_one_seed(): void
    {
        $this->giveSeeds(2);

        $this->postJson('/api/trees', [
            'seed_id' => $this->specialSeed->id,
        ], $this->headers())
            ->assertCreated()
            ->assertJsonPath('data.seed.is_special', true)
            ->assertJsonPath('data.seed.cares_per_level', 3);

        $this->assertDatabaseHas('trees', [
            'user_id' => $this->user->id,
            'seed_id' => $this->specialSeed->id,
        ]);

        $this->assertDatabaseHas('inventories', [
            'user_id' => $this->user->id,
            'shop_item_id' => $this->item->id,
            'quantity' => 1,
        ]);
    }

    public function test_special_tree_requires_available_seed(): void
    {
        $this->postJson('/api/trees', [
            'seed_id' => $this->specialSeed->id,
        ], $this->headers())->assertUnprocessable();

        $this->assertDatabaseCount('trees', 0);
    }

    public function test_special_tree_requires_idempotency_key(): void
    {
        $this->giveSeeds(1);

        $this->postJson('/api/trees', [
            'seed_id' => $this->specialSeed->id,
        ])->assertUnprocessable();

        $this->assertDatabaseCount('trees', 0);

        $this->assertEquals(
            1,
            $this->user->inventory()->first()->quantity
        );
    }

    public function test_repeated_key_does_not_consume_another_seed(): void
    {
        $this->giveSeeds(2);

        $data = ['seed_id' => $this->specialSeed->id];
        $headers = $this->headers();

        $first = $this->postJson('/api/trees', $data, $headers)
            ->assertCreated();

        $second = $this->postJson('/api/trees', $data, $headers)
            ->assertOk();

        $this->assertEquals(
            $first->json('data.id'),
            $second->json('data.id')
        );

        $this->assertDatabaseCount('trees', 1);

        $this->assertEquals(
            1,
            $this->user->inventory()->first()->quantity
        );
    }

    public function test_user_can_create_multiple_special_trees(): void
    {
        $this->giveSeeds(2);

        for ($i = 0; $i < 2; $i++) {
            $this->postJson('/api/trees', [
                'seed_id' => $this->specialSeed->id,
            ], $this->headers())->assertCreated();
        }

        $this->assertDatabaseCount('trees', 2);

        $this->assertEquals(
            0,
            $this->user->inventory()->first()->quantity
        );
    }

    public function test_user_cannot_consume_another_users_seed(): void
    {
        $other = User::factory()->create();

        $other->inventory()->create([
            'shop_item_id' => $this->item->id,
            'quantity' => 1,
        ]);

        $this->postJson('/api/trees', [
            'seed_id' => $this->specialSeed->id,
        ], $this->headers())->assertUnprocessable();

        $this->assertDatabaseCount('trees', 0);

        $this->assertEquals(
            1,
            $other->inventory()->first()->quantity
        );
    }

    public function test_basic_tree_does_not_consume_special_seed(): void
    {
        $this->giveSeeds(1);

        $basicSeed = Seed::where('is_special', false)
            ->firstOrFail();

        $this->postJson('/api/trees', [
            'seed_id' => $basicSeed->id,
        ])->assertCreated();

        $this->assertEquals(
            1,
            $this->user->inventory()->first()->quantity
        );
    }

    public function test_special_tree_levels_up_after_three_cares(): void
    {
        $this->giveSeeds(1);

        $response = $this->postJson('/api/trees', [
            'seed_id' => $this->specialSeed->id,
        ], $this->headers())->assertCreated();

        $treeId = $response->json('data.id');

        for ($i = 0; $i < 3; $i++) {
            $this->postJson("/api/trees/{$treeId}/care")
                ->assertOk();

            $this->travel(61)->minutes();
        }

        $this->assertDatabaseHas('trees', [
            'id' => $treeId,
            'level' => 1,
            'progress' => 0,
        ]);
    }
}
