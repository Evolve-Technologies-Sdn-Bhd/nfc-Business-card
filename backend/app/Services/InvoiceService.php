<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\SystemSetting;
use App\Models\Transaction;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class InvoiceService
{
    /** Logos larger than this are not embedded into the invoice snapshot. */
    private const MAX_LOGO_BYTES = 400 * 1024;

    /**
     * Default values for the admin "Invoice" configuration group.
     */
    public static function brandingDefaults(): array
    {
        return [
            'company_phone' => '',
            'company_email' => '',
            'company_website' => '',
            'footer_note' => 'Thank you for choosing NFCGo.',
            'payment_notes' => '',
            'show_bank_details' => true,
            'terms' => 'Payment due upon receipt.',
        ];
    }

    /**
     * Generate the invoice for a transaction (idempotent: one invoice per transaction).
     */
    public function generateInvoiceFromTransaction(Transaction $transaction): Invoice
    {
        $existingInvoice = Invoice::where('transaction_id', $transaction->id)
            ->whereNull('parent_invoice_id')
            ->first();
        if ($existingInvoice) {
            return $existingInvoice;
        }

        $transaction->loadMissing(['user', 'order.items']);
        $user = $transaction->user;
        if (!$user) {
            // Accounts are hard-deleted; their old payments have no one to bill.
            throw new \RuntimeException("skipped: the customer account (user #{$transaction->user_id}) no longer exists, so there is no one to invoice");
        }
        $paid = $transaction->status === 'succeeded';
        $paidAt = $paid ? ($transaction->order?->paid_at ?? $transaction->verified_at ?? $transaction->updated_at ?? now()) : null;

        $amounts = $this->prepareAmounts($transaction);
        $company = $this->getCompanyDetails();

        $invoice = Invoice::create([
            'invoice_number' => Invoice::generateInvoiceNumber(),
            'user_id' => $user->id,
            'transaction_id' => $transaction->id,
            'subtotal' => $amounts['subtotal'],
            'tax_rate' => $amounts['tax_rate'],
            'tax_amount' => $amounts['tax_amount'],
            'discount_amount' => $amounts['discount_amount'],
            'total_amount' => $amounts['total'],
            'currency' => $transaction->currency ?: 'MYR',
            'line_items' => $amounts['line_items'],
            'status' => $paid ? 'paid' : 'draft',
            'version' => 1,
            'company_details' => $company,
            'billing_details' => $this->getBillingDetails($user, $transaction),
            'metadata' => $this->paymentMetadata($transaction),
            'terms' => $company['terms'] ?? null,
            'issued_at' => $paid ? ($paidAt ?? now()) : null,
            'paid_at' => $paidAt,
            'due_date' => $paid ? ($paidAt ?? now()) : now()->addDays((int) config('invoice.defaults.payment_due_days', 30)),
        ]);

        $this->generatePDF($invoice);

        return $invoice->fresh();
    }

    /**
     * Render and store the invoice PDF from the invoice's own frozen snapshot.
     * Company and billing details come from the invoice row, so re-rendering
     * an old invoice never picks up later changes to company settings.
     */
    public function generatePDF(Invoice $invoice): string
    {
        $filename = $this->generatePdfFilename($invoice);
        $path = 'invoices/' . $invoice->invoice_number . '/' . $filename;

        Storage::put($path, $this->renderPdf($invoice)->output());

        $invoice->forceFill([
            'pdf_path' => $path,
            'pdf_filename' => $filename,
            'pdf_size' => Storage::size($path),
        ])->saveQuietly();

        return $path;
    }

    /**
     * Build the DomPDF document for an invoice (saved or unsaved sample).
     */
    public function renderPdf(Invoice $invoice, bool $sample = false)
    {
        $pdf = Pdf::loadView('invoices.pdf', [
            'invoice' => $invoice,
            'company' => $invoice->company_details ?? [],
            'customer' => $invoice->billing_details ?? [],
            'lineItems' => $invoice->line_items ?? [],
            'sample' => $sample,
        ]);

        $pdf->setPaper('a4', 'portrait');
        $pdf->setOptions([
            'isHtml5ParserEnabled' => true,
            // The logo is embedded as a data URI, so nothing needs fetching.
            'isRemoteEnabled' => false,
            'defaultFont' => 'DejaVu Sans',
        ]);

        return $pdf;
    }

    /**
     * Make sure the stored PDF exists, rebuilding it from the snapshot if the
     * file was lost (storage wipe, new server, failed first render).
     */
    public function ensurePdf(Invoice $invoice): Invoice
    {
        if (!$invoice->pdf_path || !Storage::exists($invoice->pdf_path)) {
            $this->generatePDF($invoice);
            $invoice->refresh();
        }

        return $invoice;
    }

    /**
     * Regenerate invoice (creates a new version that keeps the original snapshot).
     */
    public function regenerateInvoice(Invoice $invoice, $regeneratedBy = null): Invoice
    {
        $root = $invoice;
        while ($root->parent_invoice_id && $root->parentInvoice) {
            $root = $root->parentInvoice;
        }
        $baseNumber = $root->invoice_number;
        $nextVersion = (int) Invoice::where('id', $root->id)
            ->orWhere('invoice_number', 'like', $baseNumber . '-R%')
            ->max('version') + 1;

        $newVersion = $invoice->replicate(['pdf_path', 'pdf_filename', 'pdf_size']);
        // invoice_number is unique, so each version carries a revision suffix.
        $newVersion->invoice_number = $baseNumber . '-R' . $nextVersion;
        $newVersion->parent_invoice_id = $invoice->id;
        $newVersion->version = $nextVersion;
        $metadata = $newVersion->metadata ?? [];
        $metadata['regenerated_by'] = $regeneratedBy;
        $metadata['regenerated_at'] = now()->toIso8601String();
        $newVersion->metadata = $metadata;
        $newVersion->save();

        $this->generatePDF($newVersion);

        return $newVersion->fresh();
    }

    public function sendInvoiceEmail(Invoice $invoice): void
    {
        $this->ensurePdf($invoice);
        $invoice->user->notify(new \App\Notifications\InvoiceGenerated($invoice));
    }

    public function getSignedDownloadUrl(Invoice $invoice, int $expiresInMinutes = 60): ?string
    {
        return $invoice->getSignedDownloadUrl($expiresInMinutes);
    }

    /**
     * Download invoice PDF (attachment).
     */
    public function downloadInvoice(Invoice $invoice)
    {
        $invoice = $this->ensurePdf($invoice);

        return Storage::download($invoice->pdf_path, $invoice->pdf_filename, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    /**
     * Preview invoice PDF (inline).
     */
    public function previewInvoice(Invoice $invoice)
    {
        $invoice = $this->ensurePdf($invoice);

        return response()->file(Storage::path($invoice->pdf_path), [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $invoice->pdf_filename . '"',
        ]);
    }

    /**
     * A sample PDF built from the current company settings so admins can check
     * their letterhead. Nothing is saved.
     */
    public function brandingPreview()
    {
        $invoice = new Invoice([
            'invoice_number' => 'SAMPLE-' . now()->format('Y') . '-00000',
            'subtotal' => 219.00,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'discount_amount' => 20.00,
            'total_amount' => 199.00,
            'currency' => 'MYR',
            'status' => 'paid',
            'version' => 1,
            'line_items' => [
                ['description' => 'Premium NFC Business Card — Matte Black', 'quantity' => 1, 'unit_price' => 199.00, 'amount' => 199.00],
                ['description' => 'Standard delivery (5-7 business days)', 'quantity' => 1, 'unit_price' => 20.00, 'amount' => 20.00],
            ],
            'company_details' => $this->getCompanyDetails(),
            'billing_details' => [
                'name' => 'Sample Customer',
                'email' => 'customer@example.com',
                'phone' => '+60 12-000 0000',
                'address' => 'No. 1, Jalan Contoh',
                'city' => 'Kuala Lumpur',
                'state' => 'Wilayah Persekutuan',
                'postal_code' => '50000',
                'country' => 'Malaysia',
            ],
            'metadata' => [
                'order_number' => 'ORD-SAMPLE',
                'payment_method' => 'Online banking (FPX)',
                'payment_reference' => 'SAMPLE-REF-0001',
            ],
        ]);
        $invoice->created_at = now();
        $invoice->issued_at = now();
        $invoice->paid_at = now();
        $invoice->due_date = now();
        $invoice->terms = $invoice->company_details['terms'] ?? null;

        return $this->renderPdf($invoice, true)->stream('invoice-sample.pdf');
    }

    public function markAsIssued(Invoice $invoice, $issuedBy = null): void
    {
        $invoice->markAsIssued($issuedBy);
        $this->sendInvoiceEmail($invoice);
    }

    public function markAsCancelled(Invoice $invoice, $cancelledBy = null, $reason = null): void
    {
        $invoice->markAsCancelled($cancelledBy);

        if ($reason) {
            $metadata = $invoice->metadata ?? [];
            $metadata['cancellation_reason'] = $reason;
            $metadata['cancelled_at'] = now()->toIso8601String();
            $invoice->update(['metadata' => $metadata]);
        }
    }

    /**
     * Line items and totals. Uses the order's own items when they reconcile
     * with the amount actually charged; otherwise a single line for the
     * charged amount so the invoice never disagrees with the payment.
     */
    protected function prepareAmounts(Transaction $transaction): array
    {
        $total = round((float) $transaction->amount, 2);
        $fee = round((float) ($transaction->fee ?? 0), 2);
        $order = $transaction->order;

        if ($order && $order->items && $order->items->count() > 0) {
            $items = [];
            foreach ($order->items as $item) {
                $items[] = [
                    'description' => trim($item->name . ($item->description ? ' — ' . $item->description : '')),
                    'quantity' => (int) $item->quantity,
                    'unit_price' => round((float) $item->unit_price, 2),
                    'amount' => round((float) $item->line_total, 2),
                ];
            }

            $shipping = round((float) ($order->shipping_fee ?? 0), 2);
            if ($shipping > 0) {
                $label = $order->metadata['shipping_label'] ?? 'Shipping';
                $items[] = ['description' => $label, 'quantity' => 1, 'unit_price' => $shipping, 'amount' => $shipping];
            }
            if ($fee > 0) {
                $items[] = $this->feeLine($transaction, $fee);
            }

            $subtotal = round(array_sum(array_column($items, 'amount')), 2);
            $discount = round((float) ($order->discount_amount ?? 0), 2);
            $tax = round((float) ($order->tax_amount ?? 0), 2);

            if (abs(($subtotal - $discount + $tax) - $total) < 0.01) {
                return [
                    'line_items' => $items,
                    'subtotal' => $subtotal,
                    'discount_amount' => $discount,
                    'tax_amount' => $tax,
                    'tax_rate' => $subtotal > 0 && $tax > 0 ? round($tax / max($subtotal - $discount, 0.01) * 100, 2) : 0,
                    'total' => $total,
                ];
            }

            Log::warning('Invoice: order items do not reconcile with charged amount; using a single line', [
                'transaction_id' => $transaction->id,
                'order_id' => $order->id,
                'items_total' => $subtotal - $discount + $tax,
                'charged' => $total,
            ]);
        }

        $items = [[
            'description' => $transaction->description ?: ($order ? 'Order ' . $order->order_number : 'NFCGo purchase'),
            'quantity' => 1,
            'unit_price' => round($total - $fee, 2),
            'amount' => round($total - $fee, 2),
        ]];
        if ($fee > 0) {
            $items[] = $this->feeLine($transaction, $fee);
        }

        return [
            'line_items' => $items,
            'subtotal' => $total,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'tax_rate' => 0,
            'total' => $total,
        ];
    }

    protected function feeLine(Transaction $transaction, float $fee): array
    {
        return [
            'description' => 'Processing fee (' . $this->paymentMethodLabel($transaction) . ')',
            'quantity' => 1,
            'unit_price' => $fee,
            'amount' => $fee,
        ];
    }

    protected function paymentMetadata(Transaction $transaction): array
    {
        return array_filter([
            'transaction_id' => $transaction->transaction_id,
            'payment_rail' => $transaction->payment_rail,
            'provider' => $transaction->provider,
            'payment_method' => $this->paymentMethodLabel($transaction),
            'payment_reference' => $transaction->provider_transaction_id ?: $transaction->bank_reference_code,
            'order_id' => $transaction->order?->id,
            'order_number' => $transaction->order?->order_number,
        ], fn ($v) => $v !== null && $v !== '');
    }

    public function paymentMethodLabel(Transaction $transaction): string
    {
        return match ($transaction->payment_rail) {
            'card' => 'Credit / debit card' . ($transaction->card_last4 ? ' •••• ' . $transaction->card_last4 : ''),
            'fpx' => 'Online banking (FPX)' . ($transaction->bank_name ? ' — ' . $transaction->bank_name : ''),
            'ewallet' => 'E-wallet' . ($transaction->ewallet_type ? ' (' . ucfirst($transaction->ewallet_type) . ')' : ''),
            'manual_bank', 'manual_bank_transfer', 'bank_transfer' => 'Bank transfer' . ($transaction->bank_name ? ' — ' . $transaction->bank_name : ''),
            default => ucfirst(str_replace('_', ' ', (string) ($transaction->payment_rail ?: $transaction->provider ?: 'Payment'))),
        };
    }

    /**
     * Company letterhead snapshot from the admin Configuration (general,
     * invoice and payment groups), falling back to config/invoice.php.
     */
    public function getCompanyDetails(): array
    {
        $general = SystemSetting::getGroup('general');
        $branding = SystemSetting::getGroup('invoice', self::brandingDefaults());
        $payment = SystemSetting::getGroup('payment');
        $cfg = config('invoice.company', []);

        $address = trim((string) ($general['company_address'] ?? ''));
        if ($address === '') {
            $address = trim(implode("\n", array_filter([
                $cfg['address'] ?? null,
                trim(($cfg['postal_code'] ?? '') . ' ' . ($cfg['city'] ?? '')),
                $cfg['state'] ?? null,
                $cfg['country'] ?? null,
            ])));
        }

        $bank = null;
        if (!empty($branding['show_bank_details']) && !empty($payment['bank_account_number'])) {
            $bank = [
                'bank_name' => $payment['bank_name'] ?? '',
                'account_name' => $payment['bank_account_name'] ?? '',
                'account_number' => $payment['bank_account_number'] ?? '',
            ];
        }

        return [
            'name' => ($general['company_name'] ?? '') ?: ($cfg['name'] ?? config('app.name')),
            'reg_no' => $general['company_reg_no'] ?? '',
            'tax_id' => ($general['company_tax_id'] ?? '') ?: ($cfg['tax_id'] ?? ''),
            'address' => $address,
            'phone' => ($branding['company_phone'] ?? '') ?: ($general['support_phone'] ?? ($cfg['phone'] ?? '')),
            'email' => ($branding['company_email'] ?? '') ?: ($general['support_email'] ?? ($cfg['email'] ?? '')),
            'website' => ($branding['company_website'] ?? '') ?: ($general['app_url'] ?? ($cfg['website'] ?? '')),
            'logo_data_uri' => $this->logoDataUri(),
            'footer_note' => $branding['footer_note'] ?? '',
            'payment_notes' => $branding['payment_notes'] ?? '',
            'terms' => $branding['terms'] ?? '',
            'bank' => $bank,
        ];
    }

    /**
     * The system logo as a data URI so the PDF is self-contained and keeps the
     * logo that was current when the invoice was issued.
     */
    protected function logoDataUri(): ?string
    {
        $brand = SystemSetting::getGroup('brand');
        $candidates = array_filter([
            $brand['system_logo_path'] ?? null,
        ]);

        foreach ($candidates as $path) {
            try {
                $disk = Storage::disk('public');
                if (!$disk->exists($path) || $disk->size($path) > self::MAX_LOGO_BYTES) {
                    continue;
                }
                $mime = $disk->mimeType($path) ?: 'image/png';
                // DomPDF cannot render SVG or WebP reliably.
                if (!in_array($mime, ['image/png', 'image/jpeg', 'image/gif'], true)) {
                    continue;
                }

                return 'data:' . $mime . ';base64,' . base64_encode($disk->get($path));
            } catch (\Throwable $e) {
                Log::warning('Invoice logo could not be embedded: ' . $e->getMessage());
            }
        }

        $fallback = public_path('images/nfcgo-logo-invoice.png');
        if (is_file($fallback) && filesize($fallback) <= self::MAX_LOGO_BYTES) {
            return 'data:image/png;base64,' . base64_encode(file_get_contents($fallback));
        }

        return null;
    }

    protected function getBillingDetails(User $user, ?Transaction $transaction = null): array
    {
        $order = $transaction?->order;

        return [
            'name' => $order?->shipping_name ?: (trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) ?: ($user->name ?? $user->email)),
            'email' => $user->email,
            'phone' => $order?->shipping_phone ?: ($user->phone ?? ''),
            'company' => $user->company ?? '',
            'address' => $order?->shipping_address_line1 ?: ($user->address ?? ''),
            'city' => $order?->shipping_city ?: ($user->city ?? ''),
            'state' => $order?->shipping_state ?: ($user->state ?? ''),
            'postal_code' => $order?->shipping_postcode ?: ($user->postal_code ?? ''),
            'country' => $order?->shipping_country ?: ($user->country ?? 'Malaysia'),
        ];
    }

    protected function generatePdfFilename(Invoice $invoice): string
    {
        return $invoice->invoice_number . '.pdf';
    }
}
