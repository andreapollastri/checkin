<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Updates\Updater;
use Illuminate\Http\JsonResponse;

/**
 * What the Updates page follows while an update is asked for or running.
 */
class UpdateStatusController extends Controller
{
    public function __invoke(Updater $updater): JsonResponse
    {
        $state = $updater->state();

        return response()->json([
            'busy' => $updater->running() || $updater->requested(),
            'status' => $state['status'] ?? null,
            'message' => $state['message'] ?? null,
        ]);
    }
}
