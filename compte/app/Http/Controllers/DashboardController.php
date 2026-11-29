<?php

namespace App\Http\Controllers;

use App\Models\Module;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Tableau de bord : point d'entrée de la suite Indé'Form, avec une tuile par module. */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $workspace = $user->currentWorkspace;
        $entitlements = $workspace ? $workspace->entitlements()->get()->keyBy('module_code') : collect();

        $tiles = Module::catalogue()->map(function (Module $module) use ($entitlements) {
            $entitlement = $entitlements->get($module->code);

            return [
                'module' => $module,
                'entitlement' => $entitlement,
                'state' => match (true) {
                    ! $module->is_available => 'soon',
                    $entitlement?->grantsAccess() => 'on',
                    default => 'off',
                },
            ];
        });

        $setup = [
            ['label' => 'Adresse e-mail confirmée', 'done' => $user->hasVerifiedEmail()],
            ['label' => 'Raison sociale et SIRET de votre activité', 'done' => filled($workspace?->legal_name) && filled($workspace?->siret)],
            ['label' => 'Adresse de votre activité', 'done' => filled($workspace?->address)],
        ];

        return view('dashboard', compact('user', 'workspace', 'tiles', 'setup'));
    }
}
