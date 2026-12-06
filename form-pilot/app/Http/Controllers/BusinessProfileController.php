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
            'lunch_break_start' => ['nullable', 'required_with:lunch_break_end', 'date_format:H:i'],
            'lunch_break_end' => ['nullable', 'required_with:lunch_break_start', 'date_format:H:i', 'after:lunch_break_start'],
        ], [
            'lunch_break_end.after' => 'La fin de la pause doit être après son début.',
            'lunch_break_start.required_with' => 'Indiquez le début et la fin de la pause, ou laissez les deux vides.',
            'lunch_break_end.required_with' => 'Indiquez le début et la fin de la pause, ou laissez les deux vides.',
        ]);

        BusinessProfile::forUser($request->user()->id)->updateOrCreate([], $fields);

        return back()->with('success', 'Profil de l’entreprise enregistré.');
    }
}
