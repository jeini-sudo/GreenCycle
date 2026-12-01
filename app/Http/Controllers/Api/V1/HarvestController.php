<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\TreeResource;
use App\Models\Tree;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class HarvestController extends Controller
{
    public function store(Request $request, Tree $tree): JsonResponse
    {
        abort_unless(
            $tree->user_id === $request->user()->id,
            Response::HTTP_FORBIDDEN
        );

        $coinsEarned = $tree->harvest();

        return response()->json([
            'message' => 'Cosecha realizada con éxito',
            'coins_earned' => $coinsEarned,
            'coins' => $request->user()->refresh()->coins,
            'tree' => new TreeResource($tree->refresh()->load('seed')),
        ]);
    }
}
