<?php

namespace App\Console\Commands;

use App\Models\Subscription;
use App\Services\NotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Ends subscriptions the customer cancelled "at the end of the billing period"
 * once that moment has passed. Cancelling only records cancelled_at; before
 * this job nothing ever ended them, so they went on to renewal and dunning as
 * if the customer had simply not paid.
 *
 * Saving the status lets SubscriptionObserver mark the account inactive and
 * move the customer's cards to the Free plan.
 */
class EndCancelledSubscriptions extends Command
{
    protected $signature = 'subscriptions:end-cancelled {--dry-run : Report only, no writes}';
    protected $description = 'End subscriptions whose cancel-at-period-end date has passed.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $due = Subscription::query()
            ->whereIn('status', ['active', 'past_due'])
            ->whereNotNull('cancelled_at')
            ->where('cancelled_at', '<=', now())
            ->get();

        foreach ($due as $subscription) {
            if ($dryRun) {
                $this->line("Would end subscription {$subscription->id} (user {$subscription->user_id})");
                continue;
            }

            $subscription->update(['status' => 'cancelled']);

            if ($subscription->user) {
                try {
                    app(NotificationService::class)->create($subscription->user, 'subscription_ended', [
                        'plan' => ucfirst((string) $subscription->plan_type),
                        'action_url' => '/UserDashboard/Renew',
                        'action_text' => 'Renew',
                    ]);
                } catch (\Throwable $e) {
                    Log::warning('Plan-ended notification failed', ['subscription_id' => $subscription->id, 'e' => $e->getMessage()]);
                }
            }
        }

        Log::info('subscriptions:end-cancelled completed', [
            'ended' => $due->count(),
            'dry_run' => $dryRun,
        ]);
        $this->info(($dryRun ? '[DRY RUN] ' : '') . "Ended {$due->count()} subscription(s).");

        return Command::SUCCESS;
    }
}
