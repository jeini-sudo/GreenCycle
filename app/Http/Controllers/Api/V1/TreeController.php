<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TreeStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreTreeRequest;
use App\Http\Resources\TreeResource;
use App\Models\Seed;
use App\Models\Tree;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TreeController extends Controller
{
    public function index(Request $request)
    {
        $trees = $request->user()
            ->trees()
            ->with('seed')
            ->latest()
            ->paginate(15);

        foreach ($trees as $tree) {
            if ($tree->status === TreeStatus::Active) {
                app(DecayController::class)->applyDecay($tree);
            }
        }

        return TreeResource::collection($trees);
    }

    public function store(StoreTreeRequest $request)
    {
        $seed = Seed::findOrFail($request->integer('seed_id'));

        $tree = $seed->is_special
            ? $this->createSpecialTree($request, $seed)
            : $request->user()->trees()->create([
                'seed_id' => $seed->id,
            ]);

        return (new TreeResource($tree->load('seed')))
            ->response()
            ->setStatusCode(
                $tree->wasRecentlyCreated
                ? Response::HTTP_CREATED
                : Response::HTTP_OK
            );
    }

    public function show(Request $request, Tree $tree)
    {
        $this->ensureUserOwnsTree($request, $tree);

        app(DecayController::class)->applyDecay($tree);

        return new TreeResource($tree->load([
            'seed',
            'effects' => fn ($query) => $query
                ->with('shopItem')
                ->where('status', true)
                ->where('expires_at', '>', now()),
        ]));
    }

    private function ensureUserOwnsTree(Request $request, Tree $tree): void
    {
        abort_unless(
            $tree->user_id === $request->user()->id,
            Response::HTTP_FORBIDDEN
        );
    }

    private function createSpecialTree(
        StoreTreeRequest $request,
        Seed $seed
    ): Tree {
        $validated = validator([
            'idempotency_key' => $request->header('Idempotency-Key'),
        ], [
            'idempotency_key' => ['required', 'uuid'],
        ])->validate();

        return DB::transaction(function () use ($request, $seed, $validated) {
            $user = User::query()
                ->whereKey($request->user()->id)
                ->lockForUpdate()
                ->firstOrFail();

            $key = $validated['idempotency_key'];

            $previousTree = $user->trees()
                ->where('idempotency_key', $key)
                ->first();

            if ($previousTree) {
                abort_unless(
                    $previousTree->seed_id === $seed->id,
                    Response::HTTP_CONFLICT,
                    'Esta clave pertenece a otra operación.'
                );

                return $previousTree;
            }

            $inventory = $user->inventory()
                ->whereHas('shopItem', function ($query) {
                    $query->where('name', 'Semilla especial');
                })
                ->lockForUpdate()
                ->first();

            if (! $inventory || $inventory->quantity <= 0) {
                throw ValidationException::withMessages([
                    'seed_id' => 'No tienes semillas especiales disponibles.',
                ]);
            }

            $tree = $user->trees()->create([
                'seed_id' => $seed->id,
                'idempotency_key' => $key,
            ]);

            $inventory->decrement('quantity');

            return $tree;
        }, 3);
    }
}
