<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Display the authenticated user's profile and linked concert registrations.
     */
    public function __invoke(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $registrations = $user->registrations()->latest()->get();

        return view('auth.dashboard', [
            'user' => $user,
            'registrations' => $registrations,
        ]);
    }
}
