<?php

namespace Tests\Feature;

use App\Models\ShopItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ShopTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    private function authenticate(int $coins = 30): User
    {
        $user = User::factory()->create(['coins' => $coins]);

        Sanctum::actingAs($user);

        return $user;
    }

    private function accelerator(): ShopItem
    {
        return ShopItem::where('name', 'Acelerador')->firstOrFail();
    }

    public function test_user_can_list_shop_items(): void
    {
        $this->authenticate();

        $this->getJson('/api/shop/items')
            ->assertOk()
            ->assertJsonCount(3)
            ->assertJsonFragment([
                'name' => 'Acelerador',
                'price' => 5,
            ])
            ->assertJsonFragment([
                'name' => 'Riego automático',
                'price' => 8,
            ])
            ->assertJsonFragment([
                'name' => 'Semilla especial',
                'price' => 15,
            ]);
    }

    public function test_purchase_updates_balance_inventory_and_history(): void
    {
        $user = $this->authenticate();
        $item = $this->accelerator();

        $this->postJson('/api/shop/purchases', [
            'shop_item_id' => $item->id,
        ], [
            'Idempotency-Key' => (string) Str::uuid(),
        ])->assertCreated()
            ->assertJsonPath('coins', 25)
            ->assertJsonPath('quantity', 1);

        $this->assertDatabaseHas('inventories', [
            'user_id' => $user->id,
            'shop_item_id' => $item->id,
            'quantity' => 1,
        ]);

        $this->assertDatabaseHas('purchase_histories', [
            'user_id' => $user->id,
            'shop_item_id' => $item->id,
            'quantity' => 1,
            'unit_price' => 5,
            'coins_spent' => 5,
        ]);

        $this->assertEquals(25, $user->fresh()->coins);
    }

    public function test_multiple_purchases_increase_inventory_quantity(): void
    {
        $user = $this->authenticate();
        $item = $this->accelerator();

        for ($i = 0; $i < 2; $i++) {
            $this->postJson('/api/shop/purchases', [
                'shop_item_id' => $item->id,
            ], [
                'Idempotency-Key' => (string) Str::uuid(),
            ])->assertCreated();
        }

        $this->assertDatabaseCount('inventories', 1);
        $this->assertDatabaseCount('purchase_histories', 2);

        $this->assertDatabaseHas('inventories', [
            'user_id' => $user->id,
            'shop_item_id' => $item->id,
            'quantity' => 2,
        ]);

        $this->assertEquals(20, $user->fresh()->coins);
    }

    public function test_insufficient_coins_do_not_modify_database(): void
    {
        $user = $this->authenticate(4);
        $item = $this->accelerator();

        $this->postJson('/api/shop/purchases', [
            'shop_item_id' => $item->id,
        ], [
            'Idempotency-Key' => (string) Str::uuid(),
        ])->assertConflict()
            ->assertJsonPath('code', 'INSUFFICIENT_COINS');

        $this->assertEquals(4, $user->fresh()->coins);
        $this->assertDatabaseCount('inventories', 0);
        $this->assertDatabaseCount('purchase_histories', 0);
    }

    public function test_purchase_uses_server_price(): void
    {
        $user = $this->authenticate();
        $item = $this->accelerator();

        $this->postJson('/api/shop/purchases', [
            'shop_item_id' => $item->id,
            'price' => 0,
            'coins_spent' => 0,
            'quantity' => 100,
        ], [
            'Idempotency-Key' => (string) Str::uuid(),
        ])->assertCreated();

        $this->assertEquals(25, $user->fresh()->coins);

        $this->assertDatabaseHas('inventories', [
            'user_id' => $user->id,
            'shop_item_id' => $item->id,
            'quantity' => 1,
        ]);
    }

    public function test_repeated_purchase_key_does_not_charge_twice(): void
    {
        $user = $this->authenticate();
        $item = $this->accelerator();
        $key = (string) Str::uuid();

        $data = ['shop_item_id' => $item->id];
        $headers = ['Idempotency-Key' => $key];

        $this->postJson('/api/shop/purchases', $data, $headers)
            ->assertCreated();

        $this->postJson('/api/shop/purchases', $data, $headers)
            ->assertOk();

        $this->assertEquals(25, $user->fresh()->coins);
        $this->assertDatabaseCount('purchase_histories', 1);

        $this->assertDatabaseHas('inventories', [
            'user_id' => $user->id,
            'shop_item_id' => $item->id,
            'quantity' => 1,
        ]);
    }

    public function test_same_key_cannot_purchase_different_items(): void
    {
        $user = $this->authenticate();
        $item = $this->accelerator();

        $otherItem = ShopItem::where('name', 'Riego automático')
            ->firstOrFail();

        $headers = ['Idempotency-Key' => (string) Str::uuid()];

        $this->postJson('/api/shop/purchases', [
            'shop_item_id' => $item->id,
        ], $headers)->assertCreated();

        $this->postJson('/api/shop/purchases', [
            'shop_item_id' => $otherItem->id,
        ], $headers)->assertConflict();

        $this->assertEquals(25, $user->fresh()->coins);
        $this->assertDatabaseCount('purchase_histories', 1);
    }

    public function test_purchase_requires_valid_idempotency_key(): void
    {
        $this->authenticate();

        $data = ['shop_item_id' => $this->accelerator()->id];

        $this->postJson('/api/shop/purchases', $data)
            ->assertUnprocessable();

        $this->postJson('/api/shop/purchases', $data, [
            'Idempotency-Key' => 'invalid',
        ])->assertUnprocessable();

        $this->assertDatabaseCount('purchase_histories', 0);
    }

    public function test_nonexistent_item_cannot_be_purchased(): void
    {
        $this->authenticate();

        $this->postJson('/api/shop/purchases', [
            'shop_item_id' => 99999,
        ], [
            'Idempotency-Key' => (string) Str::uuid(),
        ])->assertUnprocessable();
    }

    public function test_unauthenticated_user_cannot_access_shop(): void
    {
        $this->getJson('/api/shop/items')
            ->assertUnauthorized();

        $this->postJson('/api/shop/purchases')
            ->assertUnauthorized();
    }
}
