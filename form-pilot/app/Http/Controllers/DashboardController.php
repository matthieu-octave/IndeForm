<?php

namespace App\Http\Controllers;

use App\Models\Intervention;
use App\Models\Invoice;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $period = now()->startOfMonth();
        $monthInterventions = Intervention::forUser(auth()->id())
            ->with('client')
            ->scheduledBetween($period, $period->copy()->endOfMonth())
            ->get();

        $billable = Intervention::forUser(auth()->id())->with('client')->billable()
            ->scheduledBetween($period, $period->copy()->endOfMonth())
            ->get();

        $estimatedRevenue = $billable->sum(fn (Intervention $intervention) => (int) round($intervention->duration_minutes / 60 * $intervention->client->hourly_rate_cents)
        );

        return view('dashboard', [
            'period' => $period,
            'plannedHours' => $monthInterventions->sum('duration_minutes') / 60,
            'estimatedRevenue' => $estimatedRevenue,
            'confirmedCount' => $billable->count(),
            'upcomingInterventions' => Intervention::forUser(auth()->id())
                ->with('client')
                ->whereDate('scheduled_on', '>=', today())
                ->orderBy('scheduled_on')
                ->orderBy('starts_at')
                ->take(6)
                ->get(),
            'pendingInterventions' => Intervention::forUser(auth()->id())
                ->with('client')
                ->where('status', 'pending_validation')
                ->whereDoesntHave('calendarConflict', fn ($query) => $query->whereNull('resolved_at'))
                ->orderBy('scheduled_on')
                ->orderBy('starts_at')
                ->get(),
            'recentInvoices' => Invoice::forUser(auth()->id())
                ->with(['client', 'lines'])
                ->latest()
                ->take(5)
                ->get(),
        ]);
    }
}
