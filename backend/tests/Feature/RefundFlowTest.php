<?php

use App\Models\Invoice;
use App\Models\Notification;
use App\Models\Refund;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * Refunds: customers request a refund for their own paid invoice; every
 * request waits for an admin; approval updates payment, invoice and order;
 * a refused gateway refund changes nothing; manual refunds need a payout
 * reference.
 */

function rfPaidInvoice(User $user, string $provider = 'manual', float $amount = 49.00): Invoice
{
    $tx = Transaction::create([
        'user_id' => $user->id,
        'type' => 'payment',
        'payment_rail' => $provider === 'fiuu' ? 'fpx' : 'manual_bank',
        'provider' => $provider,
        'provider_transaction_id' => 'ORD-' . uniqid(),
        'amount' => $amount,
        'currency' => 'MYR',
        'fee' => 0,
        'net_amount' => $amount,
        'status' => 'succeeded',
        'metadata' => $provider === 'fiuu' ? ['fiuu_tran_id' => '30012345'] : null,
    ]);

    return Invoice::where('transaction_id', $tx->id)->firstOrFail();
}

function rfAdmin(): User
{
    $admin = User::factory()->create();
    $admin->forceFill(['is_admin' => true, 'admin_role' => 'super_admin'])->save();

    return $admin;
}

function rfRequest($test, User $user, Invoice $invoice, array $overrides = [])
{
    return $test->actingAs($user, 'sanctum')->postJson('/api/refunds', array_merge([
        'invoice_id' => $invoice->id,
        'reason' => 'requested',
        'notes' => 'Ordered by mistake',
        'accept_policy' => true,
    ], $overrides));
}

beforeEach(fn () => Storage::fake());

it('lets a customer request a refund that waits for review, even for small amounts', function () {
    $user = User::factory()->create();
    $admin = rfAdmin();
    $invoice = rfPaidInvoice($user, 'manual', 20.00);

    rfRequest($this, $user, $invoice)->assertCreated()->assertJsonPath('refund.status', 'pending');

    expect(Refund::first()->status)->toBe('pending')
        ->and($invoice->transaction->fresh()->status)->toBe('succeeded')
        ->and(Notification::where('user_id', $admin->id)->exists())->toBeTrue()
        ->and(Notification::where('user_id', $user->id)->exists())->toBeTrue();

    $this->actingAs($user, 'sanctum')->getJson('/api/refunds')
        ->assertOk()->assertJsonPath('refunds.0.invoice_number', $invoice->invoice_number);
});

it('blocks duplicates, other people\'s invoices and missing details', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $invoice = rfPaidInvoice($user);

    rfRequest($this, $user, $invoice)->assertCreated();
    rfRequest($this, $user, $invoice)->assertStatus(409);
    rfRequest($this, $other, $invoice)->assertNotFound();
    rfRequest($this, $user, rfPaidInvoice($user), ['reason' => 'other', 'notes' => ''])->assertStatus(422);
    rfRequest($this, $user, rfPaidInvoice($user), ['accept_policy' => false])->assertStatus(422);
});

it('needs a payout reference to approve a manual refund, then updates payment, invoice and customer', function () {
    $user = User::factory()->create();
    $admin = rfAdmin();
    $invoice = rfPaidInvoice($user);
    rfRequest($this, $user, $invoice);
    $refund = Refund::first();

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/admin/payments/refunds/{$refund->refund_id}/process", ['action' => 'approve'])
        ->assertStatus(422);

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/admin/payments/refunds/{$refund->refund_id}/process", ['action' => 'approve', 'payout_reference' => 'MBB123'])
        ->assertOk();

    expect($refund->fresh()->status)->toBe('succeeded')
        ->and($refund->fresh()->metadata['payout_reference'])->toBe('MBB123')
        ->and($invoice->transaction->fresh()->status)->toBe('refunded')
        ->and($invoice->fresh()->status)->toBe('refunded')
        ->and((float) $invoice->fresh()->metadata['refunded_amount'])->toBe(49.0);
});

it('keeps the payment untouched when the gateway refuses the refund', function () {
    Http::fake(['*' => Http::response(['Status' => '11', 'reason' => 'Refund not allowed'], 200)]);
    $user = User::factory()->create();
    $admin = rfAdmin();
    $invoice = rfPaidInvoice($user, 'fiuu');
    rfRequest($this, $user, $invoice);
    $refund = Refund::first();

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/admin/payments/refunds/{$refund->refund_id}/process", ['action' => 'approve'])
        ->assertStatus(422)->assertJsonPath('code', 'gateway_refused');

    expect($refund->fresh()->status)->toBe('failed')
        ->and($refund->fresh()->failure_message)->toContain('not allowed')
        ->and($invoice->transaction->fresh()->status)->toBe('succeeded')
        ->and($invoice->fresh()->status)->toBe('paid');
});

it('signs the Fiuu refund call and lets the admin retry with a new RefID after a refusal', function () {
    config(['payment.providers.fiuu.merchant_id' => 'MERCH1', 'payment.providers.fiuu.secret_key' => 'SECRET']);
    Http::fakeSequence()
        ->push(['Status' => '11', 'reason' => 'Refund not allowed'], 200)
        ->push(['Status' => '00', 'RefundID' => 'R-9'], 200);
    $user = User::factory()->create();
    $admin = rfAdmin();
    $invoice = rfPaidInvoice($user, 'fiuu', 49.00);
    rfRequest($this, $user, $invoice);
    $refund = Refund::first();
    $url = "/api/admin/payments/refunds/{$refund->refund_id}/process";

    $this->actingAs($admin, 'sanctum')->postJson($url, ['action' => 'approve'])->assertStatus(422);
    $this->actingAs($admin, 'sanctum')->postJson($url, ['action' => 'approve'])->assertOk();

    $sent = collect(Http::recorded())->map(fn ($pair) => $pair[0]->data())->values();
    $first = $sent[0];
    $second = $sent[1];

    expect($first['RefID'])->toBe($refund->refund_id)
        ->and($second['RefID'])->toBe($refund->refund_id . '-2')
        ->and($first['TxnID'])->toBe('30012345')
        ->and($first['Amount'])->toBe('49.00')
        ->and($first['Signature'])->toBe(md5('P' . $first['MerchantID'] . $first['RefID'] . '30012345' . '49.00' . config('payment.providers.fiuu.secret_key')))
        ->and($refund->fresh()->status)->toBe('succeeded')
        ->and($refund->fresh()->provider_refund_id)->toBe('R-9')
        ->and($invoice->fresh()->status)->toBe('refunded');
});

it('requires a reason to reject and tells the customer', function () {
    $user = User::factory()->create();
    $admin = rfAdmin();
    rfRequest($this, $user, rfPaidInvoice($user));
    $refund = Refund::first();

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/admin/payments/refunds/{$refund->refund_id}/process", ['action' => 'reject'])
        ->assertStatus(422);
    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/admin/payments/refunds/{$refund->refund_id}/process", ['action' => 'reject', 'notes' => 'Card already shipped'])
        ->assertOk();

    expect($refund->fresh()->status)->toBe('cancelled')
        ->and(Notification::where('user_id', $user->id)->latest('id')->first()->message)->toContain('Card already shipped');

    // A declined request does not block a new one.
    rfRequest($this, $user, Invoice::find($refund->metadata['invoice_id']))->assertCreated();
});

it('sends Fiuu refunds to the fiuu.com refund API and shows a readable gateway error', function () {
    config(['payment.providers.fiuu.sandbox' => false, 'payment.providers.fiuu.refund_url' => null]);
    Http::fake(['*' => Http::response('<br /><b>Parse error</b>: syntax error', 200)]);
    $user = User::factory()->create();
    $admin = rfAdmin();
    $invoice = rfPaidInvoice($user, 'fiuu');
    rfRequest($this, $user, $invoice);
    $refund = Refund::first();

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/admin/payments/refunds/{$refund->refund_id}/process", ['action' => 'approve'])
        ->assertStatus(422)
        ->assertJsonPath('code', 'gateway_refused');

    Http::assertSent(fn ($request) => $request->url() === 'https://api.fiuu.com/RMS/API/refundAPI/index.php');
    expect($refund->fresh()->failure_message)->toBe('Fiuu returned HTTP 200: Parse error: syntax error');
});
