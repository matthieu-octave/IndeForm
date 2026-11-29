<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Invoice;
use App\Services\InvoiceDraftService;
use App\Services\InvoiceExport;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InvoiceController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'client' => ['nullable', 'integer', Rule::exists('clients', 'id')->where('user_id', $request->user()->id)],
            'status' => ['nullable', 'in:draft,issued,paid'],
        ]);

        $month = $filters['month'] ?? null;
        $clientId = $filters['client'] ?? null;

        return view('invoices.index', [
            'clients' => Client::forUser($request->user()->id)->orderBy('name')->get(),
            'filterMonth' => $month,
            'filterClientId' => $clientId,
            'filterStatus' => $filters['status'] ?? null,
            'generationMonth' => $month ?: now()->format('Y-m'),
            'invoices' => Invoice::forUser($request->user()->id)
                ->with(['client', 'lines'])
                ->when($month, fn ($query) => $query->whereDate('period', Carbon::createFromFormat('Y-m', $month)->startOfMonth()))
                ->when($clientId, fn ($query) => $query->where('client_id', $clientId))
                ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
                ->orderByDesc('period')
                ->orderBy('client_id')
                ->orderByDesc('id')
                ->get(),
        ]);
    }

    public function store(Request $request, InvoiceDraftService $invoiceDraftService)
    {
        $attributes = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
        ]);

        $invoices = $invoiceDraftService->createForMonth($attributes['month'], $request->user()->id);

        if ($invoices->isEmpty()) {
            return redirect()->route('invoices.index', ['month' => $attributes['month']])
                ->with('error', 'Aucune intervention confirmée et facturable à ajouter pour ce mois.');
        }

        return redirect()->route('invoices.index', ['month' => $attributes['month']])
            ->with('success', $invoices->count().' préparation(s) de facturation mise(s) à jour.');
    }

    public function show(Invoice $invoice)
    {
        return view('invoices.show', [
            'invoice' => $invoice->load(['client', 'lines.intervention']),
        ]);
    }

    public function export(Invoice $invoice, InvoiceExport $export)
    {
        return response()->streamDownload(function () use ($invoice, $export) {
            $stream = fopen('php://output', 'wb');
            $export->write($stream, $invoice);
            fclose($stream);
        }, "formpilot-{$invoice->period->format('Y-m')}-{$invoice->id}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function markIssued(Request $request, Invoice $invoice)
    {
        $fields = $request->validate([
            'number' => ['required', 'string', 'max:100', Rule::unique('invoices', 'number')->where('user_id', $request->user()->id)],
            'issued_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);

        $updated = Invoice::forUser($request->user()->id)->whereKey($invoice->id)->where('status', 'draft')->whereHas('lines')->update([
            ...$fields,
            'status' => 'issued',
            'draft_slot' => null,
            'billing_snapshot' => json_encode(InvoiceExport::billingFields($invoice), JSON_THROW_ON_ERROR),
        ]);

        return back()->with($updated ? 'success' : 'error', $updated ? 'Émission de la facture enregistrée.' : 'Seule une préparation contenant des prestations peut être marquée comme émise.');
    }

    public function markPaid(Request $request, Invoice $invoice)
    {
        $fields = $request->validate([
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);

        $updated = Invoice::forUser($request->user()->id)->whereKey($invoice->id)->where('status', 'issued')
            ->whereDate('issued_on', '<=', $fields['paid_on'])
            ->update(['status' => 'paid', ...$fields]);

        return back()->with($updated ? 'success' : 'error', $updated ? 'Paiement enregistré.' : 'Choisissez une date à partir de la date d’émission.');
    }

    public function destroy(Request $request, Invoice $invoice)
    {
        if ($invoice->status !== 'draft') {
            return back()->with('error', 'Seules les préparations peuvent être supprimées.');
        }

        $month = $invoice->period->format('Y-m');
        $deleted = Invoice::forUser($request->user()->id)->whereKey($invoice->id)->where('status', 'draft')->delete();

        if (! $deleted) {
            return back()->with('error', 'La préparation a déjà changé d’état.');
        }

        return redirect()->route('invoices.index', ['month' => $month])->with('success', 'Préparation supprimée : les interventions redeviennent disponibles.');
    }
}
