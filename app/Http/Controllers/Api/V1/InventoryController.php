<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TreeStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UseItemRequest;
use App\Http\Resources\EffectResource;
use App\Http\Resources\InventoryResource;
use App\Models\Effect;
use App\Models\Tree;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class InventoryController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $inventory = $request->user()
            ->inventory()
            ->with('shopItem')
            ->where('quantity', '>', 0)
            ->latest()
            ->get();

        $activeEffects = Effect::query()
            ->with('shopItem')
            ->whereHas('tree', function ($query) use ($request) {
                $query->where('user_id', $request->user()->id)
                    ->where('status', TreeStatus::Active->value);
            })
            ->where('status', true)
            ->where('expires_at', '>', now())
            ->get();

        return [
            'inventory' => InventoryResource::collection($inventory),
            'active_effects' => EffectResource::collection($activeEffects),
        ];
    }

    public function useItem(UseItemRequest $request, int $item)
    {
        return DB::transaction(function () use ($request, $item) {
            $tree = Tree::query()
                ->whereKey($request->validated('tree_id'))
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $tree->user_id === $request->user()->id,
                Response::HTTP_FORBIDDEN
            );

            $key = $request->validated('idempotency_key');

            $previousEffect = $tree->effects()
                ->where('idempotency_key', $key)
                ->first();

            if ($previousEffect) {
                if ($previousEffect->shop_item_id !== $item) {
                    return response()->json([
                        'code' => 'IDEMPOTENCY_KEY_CONFLICT',
                        'error' => 'Esta clave pertenece a otra operación.',
                    ], Response::HTTP_CONFLICT);
                }

                return response()->json([
                    'message' => 'Este ítem ya fue utilizado.',
                    'effect' => new EffectResource(
                        $previousEffect->load('shopItem')
                    ),
                    'remaining_quantity' => $request->user()
                        ->inventory()
                        ->where('shop_item_id', $item)
                        ->value('quantity') ?? 0,
                ], Response::HTTP_OK);
            }

            app(DecayController::class)->applyDecay($tree);

            if ($tree->status !== TreeStatus::Active) {
                return response()->json([
                    'code' => 'TREE_ITEM_NOT_ALLOWED',
                    'error' => 'Este árbol no puede recibir mejoras.',
                ], Response::HTTP_CONFLICT);
            }

            $inventory = $request->user()
                ->inventory()
                ->with('shopItem')
                ->where('shop_item_id', $item)
                ->lockForUpdate()
                ->first();

            if (! $inventory || $inventory->quantity <= 0) {
                return response()->json([
                    'code' => 'ITEM_NOT_AVAILABLE',
                    'error' => 'El ítem no está disponible.',
                ], Response::HTTP_CONFLICT);
            }

            $effectType = match ($inventory->shopItem->name) {
                'Acelerador' => 'accelerator',
                'Riego automático' => 'automatic_watering',
                default => null,
            };

            if ($effectType === null) {
                return response()->json([
                    'code' => 'ITEM_NOT_SUPPORTED',
                    'error' => 'Este ítem no tiene una regla de uso configurada.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            $alreadyActive = $tree->effects()
                ->where('type', $effectType)
                ->where('status', true)
                ->where('expires_at', '>', now())
                ->exists();

            if ($alreadyActive) {
                return response()->json([
                    'code' => 'EFFECT_ALREADY_ACTIVE',
                    'error' => 'Este efecto ya está activo.',
                ], Response::HTTP_CONFLICT);
            }

            $duration = match ($effectType) {
                'accelerator' => 120,
                'automatic_watering' => 360,
            };

            $effect = $tree->effects()->create([
                'shop_item_id' => $inventory->shop_item_id,
                'type' => $effectType,
                'started_at' => now(),
                'expires_at' => now()->addMinutes($duration),
                'status' => true,
                'idempotency_key' => $key,
            ]);

            $inventory->decrement('quantity');

            return response()->json([
                'message' => 'Ítem utilizado correctamente.',
                'effect' => new EffectResource($effect->load('shopItem')),
                'remaining_quantity' => $inventory->fresh()->quantity,
            ], Response::HTTP_OK);
        }, 3);
    }
}
