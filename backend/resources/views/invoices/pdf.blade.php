@php
    // Snapshot fields. Older invoices stored address parts separately and a
    // logo URL; newer ones store a single address block and an embedded logo.
    $c = is_array($company ?? null) ? $company : [];
    $addressLines = [];
    if (!empty($c['address'])) {
        $addressLines = preg_split('/\r\n|\r|\n/', trim($c['address']));
    }
    $cityLine = trim(implode(' ', array_filter([$c['postal_code'] ?? null, $c['city'] ?? null])));
    if ($cityLine !== '' && !in_array($cityLine, $addressLines, true)) {
        $addressLines[] = trim($cityLine . (!empty($c['state']) ? ', ' . $c['state'] : ''));
    }
    if (!empty($c['country']) && !empty($c['city'])) {
        $addressLines[] = $c['country'];
    }
    $addressLines = array_values(array_filter(array_map('trim', $addressLines)));

    $cust = is_array($customer ?? null) ? $customer : [];
    $custCity = trim(implode(' ', array_filter([$cust['postal_code'] ?? null, $cust['city'] ?? null])));
    $custLines = array_values(array_filter([
        $cust['company'] ?? null,
        $cust['address'] ?? null,
        trim($custCity . (!empty($cust['state']) ? ', ' . $cust['state'] : '')),
        $cust['country'] ?? null,
    ]));

    $meta = is_array($invoice->metadata ?? null) ? $invoice->metadata : [];
    $currency = $invoice->currency ?: 'MYR';
    $money = fn ($v) => $currency . ' ' . number_format((float) $v, 2);
    $date = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d M Y') : '—';
    $status = strtolower((string) $invoice->status);
    $statusLabel = ['paid' => 'Paid', 'issued' => 'Awaiting payment', 'draft' => 'Draft', 'cancelled' => 'Cancelled', 'refunded' => 'Refunded'][$status] ?? ucfirst($status);
    $bank = $c['bank'] ?? null;
    $logo = $c['logo_data_uri'] ?? null;
    $isSample = !empty($sample);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Invoice {{ $invoice->invoice_number }}</title>
<style>
    @page { margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: 'DejaVu Sans', sans-serif; font-size: 9.5pt; color: #1c2030; line-height: 1.45; }
    .band { background: #12162a; height: 10px; }
    .brass { background: #c2a068; height: 3px; }
    .page { padding: 26px 40px 120px 40px; }
    table { border-collapse: collapse; width: 100%; }
    td, th { vertical-align: top; }

    .letterhead td { padding: 0; }
    .logo { max-height: 46px; max-width: 170px; margin-bottom: 6px; }
    .company-name { font-size: 15pt; font-weight: bold; color: #12162a; letter-spacing: 0.2px; }
    .company-meta { font-size: 8pt; color: #5b6072; margin-top: 3px; }
    .company-meta span.sep { color: #c2a068; padding: 0 4px; }
    .doc-title { font-size: 22pt; font-weight: bold; color: #12162a; letter-spacing: 3px; text-align: right; }
    .doc-number { text-align: right; font-size: 9pt; color: #5b6072; margin-top: 2px; }
    .status { display: inline-block; margin-top: 8px; padding: 3px 10px; border-radius: 10px; font-size: 7.5pt; font-weight: bold; letter-spacing: 0.6px; text-transform: uppercase; }
    .status-paid { background: #e6f4ea; color: #1e6b3a; }
    .status-issued, .status-draft { background: #fdf3e1; color: #8a5a10; }
    .status-cancelled, .status-refunded { background: #fbe9e9; color: #9b2c2c; }

    .rule { border-top: 1px solid #e4dfd3; margin: 18px 0; }

    .label { font-size: 7pt; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; color: #a08550; margin-bottom: 4px; }
    .party-name { font-weight: bold; font-size: 10.5pt; color: #12162a; }
    .muted { color: #5b6072; }
    .facts td { padding: 2px 0; font-size: 8.8pt; }
    .facts td.k { color: #5b6072; width: 46%; }
    .facts td.v { color: #1c2030; text-align: right; }

    .items { margin-top: 6px; }
    .items th { background: #12162a; color: #f6f1e6; font-size: 7.5pt; letter-spacing: 0.8px; text-transform: uppercase; padding: 8px 10px; text-align: left; }
    .items td { padding: 9px 10px; border-bottom: 1px solid #ece7dc; font-size: 9pt; }
    .items tr.alt td { background: #faf7f0; }
    .r, .items th.r { text-align: right; }
    .c, .items th.c { text-align: center; }

    .totals { width: 46%; margin-left: 54%; margin-top: 10px; }
    .totals td { padding: 5px 10px; font-size: 9pt; }
    .totals td.k { color: #5b6072; }
    .totals tr.grand td { border-top: 2px solid #c2a068; font-size: 11.5pt; font-weight: bold; color: #12162a; padding-top: 9px; }

    .box { border: 1px solid #e4dfd3; background: #faf7f0; padding: 10px 12px; border-radius: 4px; }
    .box-title { font-size: 7.5pt; font-weight: bold; letter-spacing: 0.8px; text-transform: uppercase; color: #12162a; margin-bottom: 4px; }
    .small { font-size: 8.3pt; }

    .footer { position: fixed; bottom: 0; left: 0; right: 0; }
    .footer-inner { padding: 10px 40px 14px 40px; font-size: 7.5pt; color: #5b6072; }
    .footer-note { color: #12162a; font-weight: bold; font-size: 8.5pt; margin-bottom: 3px; }

    .sample { position: fixed; top: 42%; left: 0; right: 0; text-align: center; font-size: 72pt; font-weight: bold; color: rgba(194, 160, 104, 0.16); letter-spacing: 14px; }
</style>
</head>
<body>
@if($isSample)
    <div class="sample">SAMPLE</div>
@endif

<div class="band"></div>
<div class="brass"></div>

<div class="page">
    {{-- Letterhead --}}
    <table class="letterhead">
        <tr>
            <td style="width: 62%;">
                @if($logo)
                    <img src="{{ $logo }}" class="logo" alt="">
                @endif
                <div class="company-name">{{ $c['name'] ?? config('app.name') }}</div>
                @if(!empty($c['reg_no']) || !empty($c['tax_id']))
                    <div class="company-meta">
                        @if(!empty($c['reg_no']))Reg. No. {{ $c['reg_no'] }}@endif
                        @if(!empty($c['reg_no']) && !empty($c['tax_id']))<span class="sep">|</span>@endif
                        @if(!empty($c['tax_id']))SST / Tax ID {{ $c['tax_id'] }}@endif
                    </div>
                @endif
                <div class="company-meta">
                    @foreach($addressLines as $line){{ $line }}<br>@endforeach
                </div>
                <div class="company-meta">
                    @php $contact = array_values(array_filter([$c['phone'] ?? null, $c['email'] ?? null, preg_replace('#^https?://#', '', (string) ($c['website'] ?? ''))])); @endphp
                    @foreach($contact as $i => $item){{ $item }}@if($i < count($contact) - 1)<span class="sep">•</span>@endif @endforeach
                </div>
            </td>
            <td style="width: 38%;">
                <div class="doc-title">INVOICE</div>
                <div class="doc-number">{{ $invoice->invoice_number }}</div>
                <div style="text-align: right;">
                    <span class="status status-{{ $status }}">{{ $statusLabel }}</span>
                </div>
            </td>
        </tr>
    </table>

    <div class="rule"></div>

    {{-- Bill to + invoice facts --}}
    <table>
        <tr>
            <td style="width: 52%; padding-right: 24px;">
                <div class="label">Bill to</div>
                <div class="party-name">{{ $cust['name'] ?? '' }}</div>
                @if(!empty($cust['email']))<div class="muted">{{ $cust['email'] }}</div>@endif
                @if(!empty($cust['phone']))<div class="muted">{{ $cust['phone'] }}</div>@endif
                @foreach($custLines as $line)<div class="muted">{{ $line }}</div>@endforeach
            </td>
            <td style="width: 48%;">
                <div class="label">Invoice details</div>
                <table class="facts">
                    <tr><td class="k">Invoice date</td><td class="v">{{ $date($invoice->issued_at ?? $invoice->created_at) }}</td></tr>
                    <tr><td class="k">Due date</td><td class="v">{{ $date($invoice->due_date) }}</td></tr>
                    @if(!empty($meta['order_number']))
                        <tr><td class="k">Order reference</td><td class="v">{{ $meta['order_number'] }}</td></tr>
                    @endif
                    @if(!empty($meta['payment_method']))
                        <tr><td class="k">Payment method</td><td class="v">{{ $meta['payment_method'] }}</td></tr>
                    @endif
                    @if(!empty($meta['payment_reference']) || !empty($meta['transaction_id']))
                        <tr><td class="k">Payment reference</td><td class="v">{{ $meta['payment_reference'] ?? $meta['transaction_id'] }}</td></tr>
                    @endif
                    @if($invoice->version > 1)
                        <tr><td class="k">Revision</td><td class="v">{{ $invoice->version }}</td></tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    {{-- Line items --}}
    <table class="items" style="margin-top: 22px;">
        <thead>
            <tr>
                <th style="width: 54%;">Description</th>
                <th class="c" style="width: 10%;">Qty</th>
                <th class="r" style="width: 18%;">Unit price</th>
                <th class="r" style="width: 18%;">Amount</th>
            </tr>
        </thead>
        <tbody>
            @foreach(($lineItems ?? []) as $i => $item)
                <tr class="{{ $i % 2 ? 'alt' : '' }}">
                    <td>{{ $item['description'] ?? '' }}</td>
                    <td class="c">{{ $item['quantity'] ?? 1 }}</td>
                    <td class="r">{{ $money($item['unit_price'] ?? 0) }}</td>
                    <td class="r">{{ $money($item['amount'] ?? 0) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{-- Totals --}}
    <table class="totals">
        <tr><td class="k">Subtotal</td><td class="r">{{ $money($invoice->subtotal) }}</td></tr>
        @if((float) $invoice->discount_amount > 0)
            <tr><td class="k">Discount</td><td class="r">− {{ $money($invoice->discount_amount) }}</td></tr>
        @endif
        @if((float) $invoice->tax_amount > 0)
            <tr><td class="k">Tax{{ (float) $invoice->tax_rate > 0 ? ' (' . rtrim(rtrim(number_format((float) $invoice->tax_rate, 2), '0'), '.') . '%)' : '' }}</td><td class="r">{{ $money($invoice->tax_amount) }}</td></tr>
        @endif
        <tr class="grand"><td>Total</td><td class="r">{{ $money($invoice->total_amount) }}</td></tr>
        @if(in_array($status, ['paid', 'refunded'], true))
            <tr><td class="k">Amount paid</td><td class="r">{{ $money($invoice->total_amount) }}</td></tr>
        @endif
        @if(!empty($meta['refunded_amount']) && (float) $meta['refunded_amount'] > 0)
            <tr><td class="k">Refunded</td><td class="r">− {{ $money($meta['refunded_amount']) }}</td></tr>
        @endif
        @if($status === 'paid' && empty($meta['refunded_amount']))
            <tr><td class="k"><strong>Balance due</strong></td><td class="r"><strong>{{ $money(0) }}</strong></td></tr>
        @endif
    </table>

    {{-- Payment + notes --}}
    <table style="margin-top: 26px;">
        <tr>
            <td style="width: 50%; padding-right: 10px;">
                <div class="box">
                    <div class="box-title">Payment</div>
                    @if($status === 'paid')
                        <div class="small">Received{{ $invoice->paid_at ? ' on ' . $date($invoice->paid_at) : '' }}{{ !empty($meta['payment_method']) ? ' via ' . $meta['payment_method'] : '' }}. Thank you.</div>
                    @elseif($bank)
                        <div class="small">Please transfer to:</div>
                        <div class="small"><strong>{{ $bank['bank_name'] ?? '' }}</strong></div>
                        <div class="small">{{ $bank['account_name'] ?? '' }}</div>
                        <div class="small">Account no. {{ $bank['account_number'] ?? '' }}</div>
                        <div class="small muted">Use {{ $invoice->invoice_number }} as the payment reference.</div>
                    @else
                        <div class="small">Payment is due by {{ $date($invoice->due_date) }}.</div>
                    @endif
                    @if(!empty($c['payment_notes']))
                        <div class="small muted" style="margin-top: 4px;">{{ $c['payment_notes'] }}</div>
                    @endif
                </div>
            </td>
            <td style="width: 50%; padding-left: 10px;">
                @if($invoice->terms || $invoice->notes)
                    <div class="box">
                        @if($invoice->terms)
                            <div class="box-title">Terms</div>
                            <div class="small">{{ $invoice->terms }}</div>
                        @endif
                        @if($invoice->notes)
                            <div class="box-title" style="margin-top: 6px;">Notes</div>
                            <div class="small">{{ $invoice->notes }}</div>
                        @endif
                    </div>
                @endif
            </td>
        </tr>
    </table>
</div>

<div class="footer">
    <div class="brass"></div>
    <div class="footer-inner">
        <table>
            <tr>
                <td style="width: 70%;">
                    @if(!empty($c['footer_note']))
                        <div class="footer-note">{{ $c['footer_note'] }}</div>
                    @endif
                    {{ $c['name'] ?? config('app.name') }}@if(!empty($c['reg_no'])) ({{ $c['reg_no'] }})@endif.
                    This is a computer-generated invoice; no signature is required.
                </td>
                <td style="width: 30%; text-align: right;">
                    {{ $invoice->invoice_number }}
                </td>
            </tr>
        </table>
    </div>
</div>
</body>
</html>
