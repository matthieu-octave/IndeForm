<?php

namespace App\Http\Controllers;

use App\Models\BusinessProfile;
use Illuminate\Http\Request;

class BusinessProfileController extends Controller
{
    public function edit(Request $request)
    {
        return view('business-profile', ['profile' => BusinessProfile::forUser($request->user()->id)->first() ?? new BusinessProfile]);
    }

    public function update(Request $request)
    {
        $fields = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'legal_name' => ['nullable', 'string', 'max:160'],
            'siret' => ['nullable', 'digits:14'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'vat_number' => ['nullable', 'string', 'max:32'],
        ]);

        BusinessProfile::forUser($request->user()->id)->updateOrCreate([], $fields);

        return back()->with('success', 'Profil de l’entreprise enregistré.');
    }
}
