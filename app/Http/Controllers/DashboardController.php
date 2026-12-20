<?php

namespace App\Http\Controllers;

use App\Enums\ContractStatus;
use App\Models\Client;
use App\Models\Contract;
use App\Models\ContractTemplate;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('Dashboard', [
            'stats' => [
                'clients' => Client::query()->count(),
                'contracts' => Contract::query()->count(),
                'pending' => Contract::query()->where('status', ContractStatus::PendingClient)->count(),
                'templates' => ContractTemplate::query()->count(),
            ],
        ]);
    }
}
