<?php

namespace App\Http\Controllers;

use App\Models\Client;
use Illuminate\Http\Request;

class ClientController extends Controller
{
    public function index()
    {
        return view('clients.index', [
            'clients' => Client::forUser(auth()->id())->orderByDesc('active')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        Client::forUser($request->user()->id)->create($this->validatedAttributes($request));

        return redirect()->route('clients.index')->with('success', 'Client ajouté.');
    }

    public function edit(Client $client)
    {
        return view('clients.edit', compact('client'));
    }

    public function update(Request $request, Client $client)
    {
        $client->update($this->validatedAttributes($request));

        return redirect()->route('clients.index')->with('success', 'Client mis à jour.');
    }

    public function destroy(Client $client)
    {
        if ($client->interventions()->exists() || $client->invoices()->exists()) {
            return back()->with('error', 'Ce client possède des interventions ou des factures et ne peut pas être supprimé.');
        }

        $client->delete();

        return redirect()->route('clients.index')->with('success', 'Client supprimé.');
    }

    private function validatedAttributes(Request $request): array
    {
        $attributes = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'calendar_name' => ['nullable', 'string', 'max:160'],
            'module_reference_required' => ['nullable', 'boolean'],
            'contact_name' => ['nullable', 'string', 'max:160'],
            'billing_email' => ['nullable', 'email', 'max:255'],
            'billing_address' => ['nullable', 'string', 'max:1000'],
            'hourly_rate' => ['required', 'numeric', 'min:0', 'max:99999.99'],
            'active' => ['nullable', 'boolean'],
        ]);

        return [
            'name' => $attributes['name'],
            'calendar_name' => $attributes['calendar_name'] ?? null,
            'module_reference_required' => $request->boolean('module_reference_required'),
            'contact_name' => $attributes['contact_name'] ?? null,
            'billing_email' => $attributes['billing_email'] ?? null,
            'billing_address' => $attributes['billing_address'] ?? null,
            'hourly_rate_cents' => (int) round((float) $attributes['hourly_rate'] * 100),
            'active' => $request->boolean('active'),
        ];
    }
}
