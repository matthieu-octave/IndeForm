<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Module;
use App\Support\Tokens;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/me (portée « profile ») : qui est connecté, dans quel espace, avec quels modules.
 * Les modules l'appellent à la connexion puis toutes les 15 minutes : c'est ce qui propage
 * une déconnexion, une suspension ou un changement de droits (spec § 4.3 et § 5.1).
 */
class MeController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->isSuspended()) {
            Tokens::revokeAll($user);

            return response()->json(['error' => 'account_suspended', 'message' => 'Ce compte est suspendu.'], 401);
        }

        $workspace = $user->currentWorkspace;
        if (! $workspace) {
            return response()->json(['error' => 'no_workspace', 'message' => 'Aucun espace de travail.'], 403);
        }

        $entitlements = $workspace->entitlements()->get()->keyBy('module_code');
        $modules = Module::catalogue()->map(function (Module $module) use ($entitlements) {
            $row = $entitlements->get($module->code);

            return [
                'code' => $module->code,
                'name' => $module->name,
                'status' => $row?->status ?? 'none',
                'ends_at' => $row?->ends_at?->toIso8601ZuluString(),
                'url' => $module->base_url,
            ];
        })->values();

        $role = $workspace->users()->whereKey($user->id)->first()?->pivot->role ?? 'member';

        return response()->json([
            'user' => [
                'uuid' => $user->uuid,
                'name' => $user->name,
                'email' => $user->email,
                'email_verified' => $user->hasVerifiedEmail(),
            ],
            'workspace' => [
                'uuid' => $workspace->uuid,
                'name' => $workspace->name,
                'legal_name' => $workspace->legal_name,
                'siret' => $workspace->siret,
                'role' => $role,
            ],
            'modules' => $modules,
            'account_url' => route('account.show'),
        ]);
    }
}
