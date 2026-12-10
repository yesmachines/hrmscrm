<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use App\Support\SalesCrmRoles;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(private readonly DashboardService $dashboard) {}

    public function __invoke(Request $request): Response
    {
        $includeWorkFromHome = SalesCrmRoles::userHasAnyRole((int) $request->user()?->id, ['admin', 'hr']);

        return Inertia::render('dashboard', $this->dashboard->overview($includeWorkFromHome));
    }
}
