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
