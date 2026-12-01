<?php

namespace Tests\Feature;

use App\Enums\TreeStatus;
use App\Models\Seed;
use App\Models\ShopItem;
use App\Models\Tree;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Tree $tree;

    private ShopItem $item;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        $this->user = User::factory()->create();

        $seed = Seed::where('is_special', false)->firstOrFail();

        $this->tree = $this->user->trees()->create([
            'seed_id' => $seed->id,
        ]);

        $this->item = ShopItem::where('name', 'Acelerador')
            ->firstOrFail();

        $this->user->inventory()->create([
            'shop_item_id' => $this->item->id,
            'quantity' => 2,
        ]);
    }

    private function headers(): array
    {
        return [
            'Idempotency-Key' => (string) Str::uuid(),
        ];
    }

    public function test_user_can_list_only_own_inventory(): void
    {
        $other = User::factory()->create();

        $other->inventory()->create([
            'shop_item_id' => $this->item->id,
            'quantity' => 99,
        ]);

        Sanctum::actingAs($this->user);

        $this->getJson('/api/inventory')
            ->assertOk()
            ->assertJsonCount(1, 'inventory')
            ->assertJsonPath('inventory.0.quantity', 2);
    }

    public function test_empty_inventory_is_not_listed(): void
    {
        Sanctum::actingAs($this->user);

        $this->user->inventory()->update(['quantity' => 0]);

        $this->getJson('/api/inventory')
            ->assertOk()
            ->assertJsonCount(0, 'inventory');
    }

    public function test_user_can_use_accelerator(): void
    {
        Sanctum::actingAs($this->user);

        $this->postJson("/api/inventory/{$this->item->id}/use", [
            'tree_id' => $this->tree->id,
        ], $this->headers())
            ->assertOk()
            ->assertJsonPath('effect.type', 'accelerator')
            ->assertJsonPath('remaining_quantity', 1);

        $this->assertDatabaseHas('effects', [
            'tree_id' => $this->tree->id,
            'shop_item_id' => $this->item->id,
            'type' => 'accelerator',
            'status' => true,
        ]);

        $this->assertDatabaseHas('inventories', [
            'user_id' => $this->user->id,
            'shop_item_id' => $this->item->id,
            'quantity' => 1,
        ]);
    }

    public function test_user_can_use_automatic_watering(): void
    {
        Sanctum::actingAs($this->user);

        $item = ShopItem::where('name', 'Riego automático')
            ->firstOrFail();

        $this->user->inventory()->create([
            'shop_item_id' => $item->id,
            'quantity' => 1,
        ]);

        $this->postJson("/api/inventory/{$item->id}/use", [
            'tree_id' => $this->tree->id,
        ], $this->headers())
            ->assertOk()
            ->assertJsonPath('effect.type', 'automatic_watering')
            ->assertJsonPath('remaining_quantity', 0);

        $this->assertDatabaseHas('effects', [
            'tree_id' => $this->tree->id,
            'type' => 'automatic_watering',
            'status' => true,
        ]);
    }

    public function test_item_cannot_be_used_without_stock(): void
    {
        Sanctum::actingAs($this->user);

        $this->user->inventory()->update(['quantity' => 0]);

        $this->postJson("/api/inventory/{$this->item->id}/use", [
            'tree_id' => $this->tree->id,
        ], $this->headers())
            ->assertConflict()
            ->assertJsonPath('code', 'ITEM_NOT_AVAILABLE');

        $this->assertDatabaseCount('effects', 0);
    }

    public function test_user_cannot_use_item_on_another_users_tree(): void
    {
        $other = User::factory()->create();

        $tree = $other->trees()->create([
            'seed_id' => $this->tree->seed_id,
        ]);

        Sanctum::actingAs($this->user);

        $this->postJson("/api/inventory/{$this->item->id}/use", [
            'tree_id' => $tree->id,
        ], $this->headers())->assertForbidden();

        $this->assertDatabaseCount('effects', 0);

        $this->assertEquals(
            2,
            $this->user->inventory()->first()->quantity
        );
    }

    public function test_terminal_trees_cannot_receive_items(): void
    {
        Sanctum::actingAs($this->user);

        foreach ([
            TreeStatus::Mature,
            TreeStatus::Dead,
            TreeStatus::Harvested,
        ] as $status) {
            $this->tree->forceFill(['status' => $status])->save();

            $this->postJson("/api/inventory/{$this->item->id}/use", [
                'tree_id' => $this->tree->id,
            ], $this->headers())->assertConflict();
        }

        $this->assertDatabaseCount('effects', 0);

        $this->assertEquals(
            2,
            $this->user->inventory()->first()->quantity
        );
    }

    public function test_same_effect_cannot_be_activated_twice(): void
    {
        Sanctum::actingAs($this->user);

        $url = "/api/inventory/{$this->item->id}/use";
        $data = ['tree_id' => $this->tree->id];

        $this->postJson($url, $data, $this->headers())
            ->assertOk();

        $this->postJson($url, $data, $this->headers())
            ->assertConflict()
            ->assertJsonPath('code', 'EFFECT_ALREADY_ACTIVE');

        $this->assertDatabaseCount('effects', 1);

        $this->assertEquals(
            1,
            $this->user->inventory()->first()->quantity
        );
    }

    public function test_repeated_key_does_not_consume_item_twice(): void
    {
        Sanctum::actingAs($this->user);

        $url = "/api/inventory/{$this->item->id}/use";
        $data = ['tree_id' => $this->tree->id];
        $headers = $this->headers();

        $this->postJson($url, $data, $headers)->assertOk();

        $this->postJson($url, $data, $headers)->assertOk();

        $this->assertDatabaseCount('effects', 1);

        $this->assertEquals(
            1,
            $this->user->inventory()->first()->quantity
        );
    }

    public function test_repeated_key_after_expiration_does_not_consume_item(): void
    {
        Sanctum::actingAs($this->user);

        $url = "/api/inventory/{$this->item->id}/use";
        $data = ['tree_id' => $this->tree->id];
        $headers = $this->headers();

        $this->postJson($url, $data, $headers)->assertOk();

        $this->travel(3)->hours();

        $this->postJson($url, $data, $headers)->assertOk();

        $this->assertDatabaseCount('effects', 1);

        $this->assertEquals(
            1,
            $this->user->inventory()->first()->quantity
        );
    }

    public function test_same_key_cannot_activate_different_items(): void
    {
        Sanctum::actingAs($this->user);

        $otherItem = ShopItem::where('name', 'Riego automático')
            ->firstOrFail();

        $this->user->inventory()->create([
            'shop_item_id' => $otherItem->id,
            'quantity' => 1,
        ]);

        $data = ['tree_id' => $this->tree->id];
        $headers = $this->headers();

        $this->postJson(
            "/api/inventory/{$this->item->id}/use",
            $data,
            $headers
        )->assertOk();

        $this->postJson(
            "/api/inventory/{$otherItem->id}/use",
            $data,
            $headers
        )->assertConflict();

        $this->assertDatabaseCount('effects', 1);

        $this->assertDatabaseHas('inventories', [
            'user_id' => $this->user->id,
            'shop_item_id' => $otherItem->id,
            'quantity' => 1,
        ]);
    }

    public function test_use_requires_valid_idempotency_key(): void
    {
        Sanctum::actingAs($this->user);

        $url = "/api/inventory/{$this->item->id}/use";
        $data = ['tree_id' => $this->tree->id];

        $this->postJson($url, $data)
            ->assertUnprocessable();

        $this->postJson($url, $data, [
            'Idempotency-Key' => 'invalid',
        ])->assertUnprocessable();

        $this->assertDatabaseCount('effects', 0);
    }

    public function test_special_seed_cannot_be_used_as_upgrade(): void
    {
        Sanctum::actingAs($this->user);

        $item = ShopItem::where('name', 'Semilla especial')
            ->firstOrFail();

        $this->user->inventory()->create([
            'shop_item_id' => $item->id,
            'quantity' => 1,
        ]);

        $this->postJson("/api/inventory/{$item->id}/use", [
            'tree_id' => $this->tree->id,
        ], $this->headers())->assertUnprocessable();

        $this->assertDatabaseCount('effects', 0);

        $this->assertDatabaseHas('inventories', [
            'user_id' => $this->user->id,
            'shop_item_id' => $item->id,
            'quantity' => 1,
        ]);
    }

    public function test_invalid_item_route_returns_not_found(): void
    {
        Sanctum::actingAs($this->user);

        $this->postJson('/api/inventory/invalid/use', [
            'tree_id' => $this->tree->id,
        ], $this->headers())->assertNotFound();
    }

    public function test_unauthenticated_user_cannot_access_inventory(): void
    {
        $this->getJson('/api/inventory')
            ->assertUnauthorized();

        $this->postJson("/api/inventory/{$this->item->id}/use", [
            'tree_id' => $this->tree->id,
        ], $this->headers())->assertUnauthorized();
    }
}
