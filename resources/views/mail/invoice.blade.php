{{ __('mail.invoice.greeting', ['name' => $invoice->customer?->name]) }}

{{ __('mail.invoice.body', ['number' => $invoice->number, 'total' => $total, 'due' => $invoice->due_date->format('Y-m-d')]) }}

{{ __('mail.invoice.sign_off') }}
{{ $sender }}
