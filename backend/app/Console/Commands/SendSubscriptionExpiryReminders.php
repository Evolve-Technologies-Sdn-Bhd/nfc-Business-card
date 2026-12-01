<?php

namespace App\Console\Commands;

use App\Models\Subscription;
use App\Models\User;
use App\Models\Notification;
use App\Services\NotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Send push/email reminders at 7 days, 3 days, and 1 day BEFORE next_billing_date.
 * Also sends TRIAL ending reminders for users with upcoming trial_ends_at.
 *
 * Idempotent: each reminder category (7d/3d/1d/trial-7d/trial-3d) is tracked via
 * subscription.metadata["reminders"] object so we never double-send.
 */
class SendSubscriptionExpiryReminders extends Command
{
    protected $signature = 'subscriptions:send-expiry-reminders';
    protected $description = 'Send 7d / 3d / 1d expiry / trial ending reminders to active subscriptions.';

    public function handle(): int
    {
        $this->info('Sending renewal & trial reminders...');

        $active = Subscription::query()
            ->with(['user'])
            ->where('status', 'active')
            ->where(function ($q) {
                $q->whereNotNull('next_billing_date')
                  ->orWhereNotNull('trial_ends_at');
            })
            ->get();

        $sentRenewal = 0;
        $sentTrial = 0;

        foreach ($active as $sub) {
            try {
                /** @var User|null $user */
                $user = $sub->user;
                if (!$user instanceof User) {
                    continue;
                }

                $metadata = $sub->metadata ?? [];
                $sentBatches = $metadata['reminders'] ?? [];
                $dirty = false;

                // --------- Plan-ending reminders ------------------------------------
                // The plan ends on its cancellation date, or else when the paid
                // period runs out (there is no automatic charge).
                $endsAt = $sub->cancelled_at ?? $sub->next_billing_date;
                if ($endsAt) {
                    $daysUntil = max(0, (int) now()->startOfDay()->diffInDays($endsAt->startOfDay(), false));
                    foreach ([7, 3, 1] as $window) {
                        $key = "renewal_{$window}d";
                        if ($daysUntil === $window && !($sentBatches[$key] ?? false)) {
                            $this->sendRenewal($user, $sub, $window, $endsAt);
                            $sentBatches[$key] = now()->toIso8601String();
                            $sentRenewal++;
                            $dirty = true;
                        }
                    }
                }

                // -------- Trial ending reminders (trial_ends_at) ---------------------
                if ($sub->trial_ends_at && $sub->trial_ends_at->isFuture()) {
                    $daysUntil = max(0, (int) now()->startOfDay()->diffInDays($sub->trial_ends_at->startOfDay(), false));
                    foreach ([7, 3, 1] as $window) {
                        $key = "trial_{$window}d";
                        if ($daysUntil === $window && !($sentBatches[$key] ?? false)) {
                            $this->sendTrial($user, $sub, $window);
                            $sentBatches[$key] = now()->toIso8601String();
                            $sentTrial++;
                            $dirty = true;
                        }
                    }
                }

                if ($dirty) {
                    $metadata['reminders'] = $sentBatches;
                    $sub->metadata = $metadata;
                    $sub->save();
                }
            } catch (\Throwable $e) {
                Log::warning('Expiry reminder failed for sub '.$sub->id, ['e' => $e->getMessage()]);
            }
        }

        $this->table(['Category', 'Sent'], [
            ['Renewal (7d / 3d / 1d)', $sentRenewal],
            ['Trial ending (7d / 3d / 1d)', $sentTrial],
        ]);

        Log::info('subscriptions:send-expiry-reminders completed', [
            'renewal_sent' => $sentRenewal,
            'trial_sent' => $sentTrial,
            'active' => $active->count(),
        ]);

        return Command::SUCCESS;
    }

    /**
     * "Your plan ends on …": renew before then, or the cards move to Free.
     * A customer who cancelled is told it ends and how to keep it instead.
     * Sent through NotificationService, so it is e-mailed as well.
     */
    private function sendRenewal(User $user, Subscription $sub, int $days, \Carbon\CarbonInterface $endsAt): void
    {
        $cancelled = $sub->cancelled_at !== null;

        app(NotificationService::class)->create($user, $cancelled ? 'subscription_ending_cancelled' : 'subscription_ending', [
            'plan' => ucfirst((string) $sub->plan_type),
            'days' => $days,
            'date' => $endsAt->toFormattedDateString(),
            'reminder_type' => 'renewal',
            'ends_at' => $endsAt->toDateString(),
            'priority' => $days === 1 ? 'urgent' : 'high',
            'action_url' => $cancelled ? '/UserDashboard/Settings' : '/UserDashboard/Renew',
            'action_text' => $cancelled ? 'Keep subscription' : 'Renew now',
        ]);
    }

    private function sendTrial(User $user, Subscription $sub, int $days): void
    {
        if ($days === 1) {
            $title = 'Trial Period Ends Today';
            $msg = "Your {$sub->plan_name} trial period ends today. Please upgrade to a paid plan to continue enjoying all premium features.";
        } else {
            $title = 'Trial Period Ending Soon';
            $msg = "Your {$sub->plan_name} trial period will end in {$days} days. Upgrade to a paid plan before it expires.";
        }
        Notification::create([
            'user_id' => $user->id,
            'type' => 'warning',
            'title' => $title,
            'message' => $msg,
            'data' => [
                'reminder_type' => 'trial',
                'days' => $days,
                'plan' => $sub->plan_name,
                'trial_ends_at' => $sub->trial_ends_at?->toDateString(),
            ],
            'priority' => $days === 1 ? 'urgent' : 'normal',
        ]);
    }
}
