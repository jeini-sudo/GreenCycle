<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PurchaseRequest;
use App\Models\ShopItem;
use App\Models\User;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class ShopController extends Controller
{
    public function index()
    {
        return ShopItem::all();
    }

    public function store(PurchaseRequest $request)
    {
        return DB::transaction(function () use ($request) {
            $user = User::query()
                ->whereKey($request->user()->id)
                ->lockForUpdate()
                ->firstOrFail();

            $key = $request->validated('idempotency_key');

            $item = ShopItem::findOrFail(
                $request->validated('shop_item_id')
            );

            $previousPurchase = $user->purchaseHistory()
                ->where('idempotency_key', $key)
                ->first();

            if ($previousPurchase) {
                if ($previousPurchase->shop_item_id !== $item->id) {
                    return response()->json([
                        'code' => 'IDEMPOTENCY_KEY_CONFLICT',
                        'error' => 'Esta clave pertenece a otra compra.',
                    ], Response::HTTP_CONFLICT);
                }

                return response()->json([
                    'message' => 'Esta compra ya fue realizada.',
                    'shop_item_id' => $item->id,
                    'coins' => $user->coins,
                    'quantity' => $user->inventory()
                        ->where('shop_item_id', $item->id)
                        ->value('quantity') ?? 0,
                ], Response::HTTP_OK);
            }

            if ($user->coins < $item->price) {
                return response()->json([
                    'code' => 'INSUFFICIENT_COINS',
                    'error' => 'No tienes suficientes monedas.',
                ], Response::HTTP_CONFLICT);
            }

            $inventory = $user->inventory()
                ->where('shop_item_id', $item->id)
                ->lockForUpdate()
                ->first();

            if (! $inventory) {
                $inventory = $user->inventory()->create([
                    'shop_item_id' => $item->id,
                    'quantity' => 0,
                ]);
            }

            $user->decrement('coins', $item->price);

            $inventory->increment('quantity');

            $user->purchaseHistory()->create([
                'shop_item_id' => $item->id,
                'quantity' => 1,
                'unit_price' => $item->price,
                'coins_spent' => $item->price,
                'purchased_at' => now(),
                'idempotency_key' => $key,
            ]);

            return response()->json([
                'message' => 'Compra realizada con éxito.',
                'shop_item_id' => $item->id,
                'coins' => $user->coins,
                'quantity' => $inventory->quantity,
            ], Response::HTTP_CREATED);
        }, 3);
    }
}
