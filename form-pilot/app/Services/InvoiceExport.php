<?php

namespace App\Services;

use App\Models\BusinessProfile;
use App\Models\Invoice;
use App\Models\InvoiceLine;

class InvoiceExport
{
    public static function billingFields(Invoice $invoice): array
    {
        return [
            'issuer' => BusinessProfile::forUser($invoice->user_id)->first()?->only(['name', 'legal_name', 'siret', 'email', 'address', 'vat_number']) ?? [],
            'client' => $invoice->client->only(['name', 'billing_email', 'billing_address']),
        ];
    }

    public function write($stream, Invoice $invoice): void
    {
        $invoice->loadMissing(['client', 'lines.intervention.client']);
        $billing = $invoice->billing_snapshot ?? self::billingFields($invoice);
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, [
            'Désignation', 'Date', 'Organisme agenda', 'Groupe', 'Référence module', 'Intitulé',
            'Début', 'Fin', 'Lieu', 'Durée (min)', 'Tarif horaire HT', 'Montant HT', 'Devise',
            'Client', 'E-mail client', 'Adresse client', 'Émetteur', 'Nom légal émetteur',
            'SIRET émetteur', 'E-mail émetteur', 'Adresse émetteur', 'TVA émetteur', 'N° facture', 'Date émission',
        ], ';', '"', '');

        foreach ($invoice->lines->sortBy(['service_date', 'id']) as $line) {
            $planning = $line->planning_snapshot ?? InvoiceLine::planningFields($line->intervention);
            $issuer = $billing['issuer'];
            $client = $billing['client'];

            fputcsv($stream, array_map($this->safeCell(...), [
                $line->description, $line->service_date->format('d/m/Y'),
                $planning['organisation'], $planning['group'], $planning['reference'], $planning['title'],
                $planning['start'], $planning['end'], $planning['location'],
                $line->quantity_minutes,
                number_format($line->unit_price_cents / 100, 2, ',', ''),
                number_format($line->subtotal_cents / 100, 2, ',', ''),
                'EUR', $client['name'], $client['billing_email'], $client['billing_address'],
                $issuer['name'] ?? null, $issuer['legal_name'] ?? null, $issuer['siret'] ?? null,
                $issuer['email'] ?? null, $issuer['address'] ?? null, $issuer['vat_number'] ?? null,
                $invoice->number, $invoice->issued_on?->format('d/m/Y'),
            ]), ';', '"', '');
        }
    }

    private function safeCell(string|int|null $value): string|int|null
    {
        if (is_string($value) && preg_match('/^(?:\s*[=+\-@]|[\t\r\n])/u', $value)) {
            return "'".$value;
        }

        return $value;
    }
}
