@php
    $snapshot = $invoice->annex_template_snapshot ?? [];
    $tariff = number_format($invoice->annexSubtotal(), 2, ',', '.');
    $tariffCurrency = $invoice->currency === 'RON' ? 'lei' : $invoice->currency;
    $contractDate = filled($snapshot['contract_date'] ?? null)
        ? \Illuminate\Support\Carbon::parse($snapshot['contract_date'])->format('d.m.Y')
        : null;
@endphp
<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="utf-8">
    <title>Anexa {{ $invoice->annex_number }}</title>
    <style>
        @page { size: A4 portrait; margin: 24mm 23mm 20mm; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #111; font-family: "DejaVu Serif", serif; font-size: 12.5pt; line-height: 1.42; }
        h1 { margin: 5mm 0 8mm; text-align: center; font-size: 18pt; line-height: 1.25; }
        .contract { margin: 0 0 9mm; text-align: center; font-size: 14pt; font-weight: bold; }
        .section-title { margin: 7mm 0 4mm; font-size: 13.5pt; font-weight: bold; }
        .center { text-align: center; }
        ul { margin: 5mm 0 7mm 8mm; padding-left: 7mm; font-family: "DejaVu Sans", sans-serif; font-size: 11.5pt; }
        li { margin: 1.2mm 0; padding-left: 1mm; }
        .payment { margin-left: 28mm; }
        .signatures { width: 100%; margin-top: 14mm; border-collapse: collapse; }
        .signatures td { width: 50%; vertical-align: top; padding-right: 10mm; }
        .party { margin-top: 1mm; font-weight: bold; }
    </style>
</head>
<body>
    <h1>ANEXA Nr. {{ $invoice->annex_number }} din {{ $invoice->annex_date?->format('d.m.Y') }}</h1>

    @if (filled($snapshot['contract_number'] ?? null) || $contractDate)
        <p class="contract">Parte integrantă a contractului nr. {{ $snapshot['contract_number'] ?? '' }}{{ filled($snapshot['contract_number'] ?? null) && $contractDate ? '/' : '' }}{{ $contractDate }}</p>
    @endif

    <p class="section-title center">1. Prestatorul se obligă să presteze Beneficiarului<br>următoarele servicii:</p>
    <ul>
        @foreach ($invoice->annex_tasks ?? [] as $task)
            <li>{{ $task }}</li>
        @endforeach
    </ul>

    <p class="section-title">2. Tariful serviciilor prestate este de {{ $tariff }} {{ $tariffCurrency }}{{ (float) $invoice->vat_rate > 0 ? ' + TVA' : '' }}</p>

    <p class="section-title">3. Plata serviciilor se va efectua după cum urmează:</p>
    <p class="payment"><strong>• se va achita în termen de max {{ $snapshot['payment_terms_days'] ?? config('annex.default_payment_days') }} zile de la data primirii facturii</strong></p>

    <p class="section-title center">4. Prezenta anexă a fost încheiată azi {{ $invoice->annex_date?->format('d/m/Y') }} în {{ $snapshot['copies'] ?? config('annex.default_copies') }} exemplare, câte unul pentru fiecare parte.</p>

    <table class="signatures">
        <tr>
            <td>Prestator,<div class="party">{{ $snapshot['provider_name'] ?? config('annex.provider_name') }}</div></td>
            <td>Beneficiar,<div class="party">{{ $snapshot['beneficiary_name'] ?? $invoice->company->name }}</div></td>
        </tr>
    </table>
</body>
</html>
