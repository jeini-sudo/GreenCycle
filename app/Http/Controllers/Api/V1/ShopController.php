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

            $item = ShopItem::findOrFail(
                $request->validated('shop_item_id')
            );

            if ($user->coins < $item->prize) {
                return response()->json([
                    'code' => 'INSUFFICIENT_COINS',
                    'error' => 'No tienes suficientes monedas.',
                ], Response::HTTP_CONFLICT);
            }

            $inventory = $user->inventory()->firstOrCreate(
                ['shop_item_id' => $item->id],
                ['quantity' => 0]
            );

            $user->decrement('coins', $item->prize);

            $inventory->increment('quantity');

            $user->purchases_history()->create([
                'shop_item_id' => $item->id,
                'count_items' => 1,
                'unit_price' => $item->prize,
                'discounted_coins' => $item->prize,
                'purchased_time' => now(),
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
