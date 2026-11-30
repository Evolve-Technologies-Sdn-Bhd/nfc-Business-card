<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Re-send the email verification link to accounts that never verified.
 *
 * Verification links sent before the inbox-click fix returned a 500 and
 * signed links expire after auth.verification.expire minutes, so those
 * accounts need a fresh link. Run with --dry-run first to see who is targeted.
 *
 *   php artisan users:resend-verification --dry-run
 *   php artisan users:resend-verification --since=2026-11-01
 *   php artisan users:resend-verification --email=a@example.com --email=b@example.com
 */
class ResendEmailVerifications extends Command
{
    protected $signature = 'users:resend-verification
        {--dry-run : List the accounts only, send nothing}
        {--email=* : Only these addresses}
        {--since= : Only accounts registered on or after this date (Y-m-d)}
        {--limit=200 : Send at most this many in one run (Gmail caps daily sends)}
        {--sleep=1 : Seconds to wait between sends}';

    protected $description = 'Re-send the email verification link to accounts that have not verified yet.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $limit = max(1, (int) $this->option('limit'));
        $sleep = max(0, (int) $this->option('sleep'));

        $query = User::query()
            ->whereNull('email_verified_at')
            ->whereNotNull('email')
            ->orderBy('id');

        if ($emails = array_filter((array) $this->option('email'))) {
            $query->whereIn('email', $emails);
        }

        if ($since = $this->option('since')) {
            $query->whereDate('created_at', '>=', $since);
        }

        $total = (clone $query)->count();
        $users = $query->limit($limit)->get(['id', 'email', 'first_name', 'created_at']);

        if ($users->isEmpty()) {
            $this->info('No unverified accounts match.');
            return Command::SUCCESS;
        }

        $this->table(
            ['ID', 'Email', 'Registered'],
            $users->map(fn ($u) => [$u->id, $u->email, (string) $u->created_at])->all()
        );
        $this->line("Matched {$total} unverified account(s); this run covers {$users->count()}.");

        if ($dryRun) {
            $this->warn('[DRY RUN] Nothing was sent.');
            return Command::SUCCESS;
        }

        $sent = 0;
        $failed = 0;

        foreach ($users as $user) {
            try {
                // Load the full model so the notification has everything it needs.
                User::find($user->id)?->sendEmailVerificationNotification();
                $sent++;
                $this->line("Sent to {$user->email}");
            } catch (\Throwable $e) {
                $failed++;
                $this->error("Failed for {$user->email}: {$e->getMessage()}");
                Log::warning('Verification resend failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
            }

            if ($sleep > 0) {
                sleep($sleep);
            }
        }

        $this->table(['Result', 'Count'], [['Sent', $sent], ['Failed', $failed]]);
        Log::info('users:resend-verification completed', ['sent' => $sent, 'failed' => $failed]);

        return $failed > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
