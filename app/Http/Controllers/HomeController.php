<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    /** Envía a cada usuario a la pantalla principal de su rol. */
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();

        return match (true) {
            $user->isAdmin() => redirect()->route('admin.dashboard'),
            $user->isOperator() => redirect()->route('operator.imports.index'),
            default => redirect()->route('client.imports.index'),
        };
    }
}
