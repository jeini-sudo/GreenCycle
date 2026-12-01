<?php

namespace App\Http\Controllers\Api\V1;


use App\Http\Controllers\Controller;
use App\Http\Resources\TreeResource;
use App\Models\Tree;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;


class HarvestedController extends Controller
{
     public function store(Request $request, Tree $tree): JsonResponse
    {
        // 404 y no 403, para no revelar que el árbol de otra persona existe.
        abort_unless($tree->user_id === $request->user()->id, Response::HTTP_NOT_FOUND);

        $coinsEarned = $tree->harvest();

        return response()->json([
            'message' => 'Cosecha realizada con éxito',
            'coins_earned' => $coinsEarned,
            // refresh(): el usuario que teníamos en memoria no sabe de la suma.
            'coins' => $request->user()->refresh()->coins,
            'tree' => new TreeResource($tree->refresh()->load('seed')),
        ]);
    }
}
