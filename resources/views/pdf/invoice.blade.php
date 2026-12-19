{{--
    Invoice PDF (FR-3.3). dompdf supports a subset of CSS 2.1: tables for
    layout, no flexbox or grid. The SPA's preview pane mirrors this layout.
--}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('documents.invoice') }} {{ $invoice->number }}</title>
    <style>
        * { font-family: DejaVu Sans, sans-serif; }
        body { font-size: 10pt; color: #1f2937; margin: 0; }
        h1 { font-size: 20pt; margin: 0 0 4pt; }
        .muted { color: #6b7280; }
        .right { text-align: right; }
        table { width: 100%; border-collapse: collapse; }
        .meta td { padding: 2pt 0; vertical-align: top; }
        .lines { margin-top: 18pt; }
        .lines th { text-align: left; border-bottom: 1pt solid #9ca3af; padding: 4pt; font-size: 9pt; }
        .lines td { border-bottom: 0.5pt solid #e5e7eb; padding: 4pt; vertical-align: top; }
        .totals { width: 45%; margin-left: 55%; margin-top: 10pt; }
        .totals td { padding: 3pt 4pt; }
        .totals .grand td { border-top: 1pt solid #1f2937; font-weight: bold; font-size: 11pt; }
        .stamp { position: fixed; top: 35%; left: 20%; font-size: 72pt; color: #dc2626; opacity: 0.15; transform: rotate(-30deg); }
    </style>
</head>
<body>
    @if ($invoice->status->value === 'void')
        <div class="stamp">{{ __('documents.void') }}</div>
    @elseif ($invoice->status->value === 'draft')
        <div class="stamp">{{ __('documents.draft') }}</div>
    @endif

    <table class="meta">
        <tr>
            <td>
                <h1>{{ __('documents.invoice') }}</h1>
                <div><strong>{{ $tenant->name }}</strong></div>
            </td>
            <td class="right">
                <div><span class="muted">{{ __('documents.number') }}</span> {{ $invoice->number ?? '—' }}</div>
                <div><span class="muted">{{ __('documents.issue_date') }}</span> {{ $invoice->issue_date->format('Y-m-d') }}</div>
                <div><span class="muted">{{ __('documents.due_date') }}</span> {{ $invoice->due_date->format('Y-m-d') }}</div>
                @if ($invoice->reference)
                    <div><span class="muted">{{ __('documents.reference') }}</span> {{ $invoice->reference }}</div>
                @endif
            </td>
        </tr>
    </table>

    <div style="margin-top: 14pt;">
        <div class="muted">{{ __('documents.bill_to') }}</div>
        <div><strong>{{ $invoice->customer?->name }}</strong></div>
        {{-- jsonb does not keep key order: print the fields in address order. --}}
        @foreach (['line1', 'line2', 'city', 'region', 'postal_code', 'country'] as $field)
            @if (! empty($invoice->customer?->billing_address[$field] ?? null))
                <div>{{ $invoice->customer->billing_address[$field] }}</div>
            @endif
        @endforeach
        @if ($invoice->customer?->email)
            <div>{{ $invoice->customer->email }}</div>
        @endif
    </div>

    <table class="lines">
        <thead>
            <tr>
                <th>{{ __('documents.description') }}</th>
                <th class="right">{{ __('documents.quantity') }}</th>
                <th class="right">{{ __('documents.unit_price') }}</th>
                <th class="right">{{ __('documents.tax') }}</th>
                <th class="right">{{ __('documents.amount') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->lines as $line)
                <tr>
                    <td>{{ $line->description }}</td>
                    <td class="right">{{ rtrim(rtrim($line->quantity, '0'), '.') }}</td>
                    <td class="right">{{ $money($line->unit_price_minor) }}</td>
                    <td class="right">{{ $line->tax_rate !== null ? rtrim(rtrim($line->tax_rate, '0'), '.').'%' : '—' }}</td>
                    <td class="right">{{ $money($line->line_total_minor) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>{{ __('documents.subtotal') }}</td><td class="right">{{ $money($invoice->subtotal_minor) }}</td></tr>
        @if ($invoice->discount_minor > 0)
            <tr><td>{{ __('documents.discount') }}</td><td class="right">−{{ $money($invoice->discount_minor) }}</td></tr>
        @endif
        <tr><td>{{ __('documents.tax') }}</td><td class="right">{{ $money($invoice->tax_minor) }}</td></tr>
        <tr class="grand"><td>{{ __('documents.total') }}</td><td class="right">{{ $money($invoice->total_minor) }}</td></tr>
    </table>

    @if ($invoice->currency !== $tenant->base_currency)
        <p class="muted">{{ __('documents.exchange_rate', ['currency' => $invoice->currency, 'rate' => $invoice->fx_rate, 'base' => $tenant->base_currency]) }}</p>
    @endif

    @if ($invoice->notes)
        <div style="margin-top: 18pt;">
            <div class="muted">{{ __('documents.notes') }}</div>
            <div>{!! nl2br(e($invoice->notes)) !!}</div>
        </div>
    @endif
</body>
</html>
