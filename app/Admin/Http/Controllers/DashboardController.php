<?php

namespace App\Admin\Http\Controllers;

use App\Admin\Registry;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $home = Registry::home($request->user());
        if ($home) {
            return redirect()->route($home);
        }

        return Inertia::render('admin/dashboard', [...Registry::dashboard($request->user()), 'sections' => Registry::stats($request->user())]);
    }
}
