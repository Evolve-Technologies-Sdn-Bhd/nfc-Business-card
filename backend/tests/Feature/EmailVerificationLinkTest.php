<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

function verificationUrlFor(User $user): string
{
    $url = null;
    Notification::fake();
    $user->sendEmailVerificationNotification();
    Notification::assertSentTo($user, VerifyEmail::class, function ($n) use ($user, &$url) {
        $url = $n->toMail($user)->actionUrl;
        return true;
    });

    return $url;
}

it('verifies the email when the link is clicked from the inbox (not logged in)', function () {
    $user = User::factory()->unverified()->create();
    $url = verificationUrlFor($user);

    $this->get($url)->assertRedirectContains('/UserAccount/login?email_verified=1');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('rejects a tampered verification link', function () {
    $user = User::factory()->unverified()->create();
    $url = verificationUrlFor($user) . 'x';

    $this->get($url)->assertForbidden();
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('re-sends verification only to unverified accounts, and not on a dry run', function () {
    Notification::fake();
    $unverified = User::factory()->unverified()->create();
    $verified = User::factory()->create(['email_verified_at' => now()]);

    $this->artisan('users:resend-verification', ['--dry-run' => true, '--sleep' => 0])->assertSuccessful();
    Notification::assertNothingSent();

    $this->artisan('users:resend-verification', ['--sleep' => 0])->assertSuccessful();
    Notification::assertSentTo($unverified, VerifyEmail::class);
    Notification::assertNotSentTo($verified, VerifyEmail::class);
});
