<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * The launcher: every application the person may sign in to.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('dashboard', [
            'user' => $user,
            'clients' => $user->accessibleClients()->get(),
            'hasSecondFactor' => $user->hasSecondFactor(),
        ]);
    }
}
