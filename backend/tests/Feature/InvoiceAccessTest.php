<?php

use App\Models\Invoice;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

/**
 * Invoices: issued for every successful payment (whichever flow confirmed
 * it), downloadable by their owner with the portal token, reachable from an
 * emailed signed link, and never by anyone else.
 */

function invTestPaidTransaction(User $user, array $overrides = []): Transaction
{
    return Transaction::create(array_merge([
        'user_id' => $user->id,
        'type' => 'payment',
        'payment_rail' => 'manual_bank',
        'provider' => 'manual',
        'amount' => 49.00,
        'currency' => 'MYR',
        'fee' => 0,
        'net_amount' => 49.00,
        'status' => 'pending',
        'description' => 'Premium NFC card',
    ], $overrides));
}

beforeEach(function () {
    Storage::fake();
});

it('issues an invoice when a pending payment is marked successful', function () {
    $user = User::factory()->create();
    $tx = invTestPaidTransaction($user);
    expect(Invoice::where('transaction_id', $tx->id)->exists())->toBeFalse();

    $tx->update(['status' => 'succeeded']);

    $invoice = Invoice::where('transaction_id', $tx->id)->first();
    expect($invoice)->not->toBeNull()
        ->and($invoice->status)->toBe('paid')
        ->and((float) $invoice->total_amount)->toBe(49.0)
        ->and(Storage::exists($invoice->pdf_path))->toBeTrue();
});

it('skips payments whose customer account was deleted, with a clear reason', function () {
    $user = User::factory()->create();
    $tx = invTestPaidTransaction($user);
    $user->delete();

    $tx->refresh()->update(['status' => 'succeeded']); // observer must not crash the payment update
    expect(Invoice::count())->toBe(0);

    $this->artisan('invoices:backfill')
        ->expectsOutputToContain('no longer exists')
        ->assertExitCode(0);
});

it('issues only one invoice per transaction', function () {
    $user = User::factory()->create();
    $tx = invTestPaidTransaction($user, ['status' => 'succeeded']);
    $tx->update(['description' => 'changed']);
    app(\App\Services\InvoiceService::class)->generateInvoiceFromTransaction($tx);

    expect(Invoice::where('transaction_id', $tx->id)->count())->toBe(1);
});

it('lets the owner download with the portal token, but not another user', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $tx = invTestPaidTransaction($owner, ['status' => 'succeeded']);
    $invoice = Invoice::where('transaction_id', $tx->id)->firstOrFail();

    $this->actingAs($owner, 'sanctum')
        ->get("/api/invoices/{$invoice->id}/download")
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    $this->actingAs($other, 'sanctum')
        ->getJson("/api/invoices/{$invoice->id}/download")
        ->assertForbidden();
});

it('serves the emailed signed link without a login and rejects a tampered one', function () {
    $owner = User::factory()->create();
    $tx = invTestPaidTransaction($owner, ['status' => 'succeeded']);
    $invoice = Invoice::where('transaction_id', $tx->id)->firstOrFail();

    $url = $invoice->getSignedDownloadUrl(10);
    $this->get($url)->assertOk();
    $this->get($url . 'x')->assertForbidden();
});

it('rebuilds a missing PDF instead of failing', function () {
    $owner = User::factory()->create();
    $tx = invTestPaidTransaction($owner, ['status' => 'succeeded']);
    $invoice = Invoice::where('transaction_id', $tx->id)->firstOrFail();
    Storage::delete($invoice->pdf_path);

    $this->actingAs($owner, 'sanctum')
        ->get("/api/invoices/{$invoice->id}/preview")
        ->assertOk();
});

it('gives regenerated versions a unique number and keeps the original snapshot', function () {
    $owner = User::factory()->create();
    $tx = invTestPaidTransaction($owner, ['status' => 'succeeded']);
    $invoice = Invoice::where('transaction_id', $tx->id)->firstOrFail();
    $snapshot = $invoice->company_details;

    \App\Models\SystemSetting::putGroup('general', ['company_name' => 'Renamed Sdn Bhd']);
    $v2 = app(\App\Services\InvoiceService::class)->regenerateInvoice($invoice);

    expect($v2->invoice_number)->toBe($invoice->invoice_number . '-R2')
        ->and($v2->company_details['name'])->toBe($snapshot['name'])
        ->and(Invoice::generateInvoiceNumber())->toEndWith('-00002');
});
