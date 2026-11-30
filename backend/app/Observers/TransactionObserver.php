<?php

namespace App\Observers;

use App\Models\Transaction;
use App\Services\InvoiceService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Facades\Log;

/**
 * Issue the invoice whenever a transaction becomes successful.
 *
 * Payments are confirmed in several places (Fiuu webhook, admin payment
 * verification, manual bank verification, admin override, user receipt
 * confirmation, renewals). Only some of them generated an invoice, which is
 * why customers paid but had nothing to download. Hooking the status change
 * covers every path; generation is idempotent per transaction.
 */
class TransactionObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(private InvoiceService $invoiceService)
    {
    }

    public function saved(Transaction $transaction): void
    {
        if ($transaction->status !== 'succeeded') {
            return;
        }

        if (!$transaction->wasRecentlyCreated && !$transaction->wasChanged('status')) {
            return;
        }

        try {
            $this->invoiceService->generateInvoiceFromTransaction($transaction);
        } catch (\Throwable $e) {
            // Never fail the payment confirmation because the PDF failed;
            // `php artisan invoices:backfill` issues anything missed.
            Log::error('Automatic invoice generation failed', [
                'transaction_id' => $transaction->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
