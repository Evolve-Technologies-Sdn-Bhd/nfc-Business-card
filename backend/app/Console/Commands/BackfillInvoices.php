<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Models\Transaction;
use App\Services\InvoiceService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Issue invoices for successful transactions that never got one (payments
 * confirmed by flows that did not generate invoices before the observer
 * existed), and rebuild PDFs whose files are missing. Existing invoices keep
 * their numbers and frozen company/billing snapshot.
 */
class BackfillInvoices extends Command
{
    protected $signature = 'invoices:backfill {--dry-run : List what would be done without writing anything}';

    protected $description = 'Create missing invoices for successful payments and rebuild missing invoice PDFs';

    public function handle(InvoiceService $invoiceService): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $missing = Transaction::where('status', 'succeeded')
            ->whereNotIn('id', Invoice::whereNotNull('transaction_id')->select('transaction_id'))
            ->orderBy('id')
            ->get();

        $this->info(sprintf('%d successful transaction(s) without an invoice.', $missing->count()));

        $created = 0;
        foreach ($missing as $transaction) {
            if ($dryRun) {
                $this->line("  would issue for transaction #{$transaction->id} ({$transaction->currency} {$transaction->amount})");
                continue;
            }
            try {
                $invoice = $invoiceService->generateInvoiceFromTransaction($transaction);
                $created++;
                $this->line("  issued {$invoice->invoice_number} for transaction #{$transaction->id}");
            } catch (\Throwable $e) {
                $this->error("  transaction #{$transaction->id}: {$e->getMessage()}");
            }
        }

        $rebuilt = 0;
        Invoice::orderBy('id')->chunkById(100, function ($invoices) use ($invoiceService, $dryRun, &$rebuilt) {
            foreach ($invoices as $invoice) {
                if ($invoice->pdf_path && Storage::exists($invoice->pdf_path)) {
                    continue;
                }
                if ($dryRun) {
                    $this->line("  would rebuild PDF for {$invoice->invoice_number}");
                    continue;
                }
                try {
                    $invoiceService->generatePDF($invoice);
                    $rebuilt++;
                } catch (\Throwable $e) {
                    $this->error("  {$invoice->invoice_number}: {$e->getMessage()}");
                }
            }
        });

        $this->info($dryRun ? 'Dry run complete.' : "Issued {$created} invoice(s); rebuilt {$rebuilt} PDF(s).");

        return self::SUCCESS;
    }
}
