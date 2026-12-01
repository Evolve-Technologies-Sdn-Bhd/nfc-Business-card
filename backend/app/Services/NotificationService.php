<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\User;

class NotificationService
{
    /**
     * Notification type templates
     */
    /**
     * Activity about the user's public profile; the user can turn these off
     * (UserNotificationPreference::profile_views).
     */
    public const PROFILE_ACTIVITY_TYPES = ['link_milestone', 'landing_page_viewed'];

    private const TEMPLATES = [
        'registration_success' => [
            'title' => 'Welcome to NFC GO!',
            'message' => 'Your account has been successfully created. Start building your digital profile now!',
            'icon' => '🎉',
            'priority' => 'normal',
        ],
        'email_verification' => [
            'title' => 'Verify Your Email',
            'message' => 'Please verify your email address to activate all features.',
            'icon' => '✉️',
            'priority' => 'high',
        ],
        'login_new_device' => [
            'title' => 'New Device Login',
            'message' => 'Your account was accessed from a new device. If this wasn\'t you, please secure your account.',
            'icon' => '🔒',
            'priority' => 'high',
        ],
        'profile_updated' => [
            'title' => 'Profile Updated',
            'message' => 'Your profile has been successfully updated.',
            'icon' => '✅',
            'priority' => 'low',
        ],
        'link_milestone' => [
            'title' => 'Milestone Reached!',
            'message' => 'Congratulations! Your link has reached {milestone} views.',
            'icon' => '🎯',
            'priority' => 'normal',
        ],
        'landing_page_viewed' => [
            'title' => 'Landing Page Activity',
            'message' => 'Your landing page was viewed {count} times today.',
            'icon' => '👀',
            'priority' => 'low',
        ],
        'contact_request' => [
            'title' => 'New Contact Request',
            'message' => 'You have received a new contact request from {name}.',
            'icon' => '📧',
            'priority' => 'normal',
        ],
        // Subscription lifecycle. Plans are renewed by the customer (there is no
        // automatic charge), so these say when the plan ends and how to renew.
        // High priority, so each one is also e-mailed.
        'subscription_ending' => [
            'title' => 'Your {plan} plan ends in {days} day(s)',
            'message' => 'Your {plan} plan ends on {date}. Renew before then to keep it. Otherwise your cards and profile move to the Free plan and its limits.',
            'icon' => '⏳',
            'priority' => 'high',
        ],
        'subscription_ending_cancelled' => [
            'title' => 'Your {plan} plan ends in {days} day(s)',
            'message' => 'You cancelled your {plan} plan, so it ends on {date}. After that your cards and profile move to the Free plan. Changed your mind? Keep your subscription in Settings.',
            'icon' => '⏳',
            'priority' => 'high',
        ],
        'subscription_payment_due' => [
            'title' => 'Your {plan} plan has ended',
            'message' => 'Your {plan} plan ended on {date}. Renew now to keep it. If it is not renewed, your cards and profile move to the Free plan.',
            'icon' => '⚠️',
            'priority' => 'urgent',
        ],
        'subscription_ended' => [
            'title' => 'Your cards are now on the Free plan',
            'message' => 'Your {plan} plan has ended, so your cards and profile moved to the Free plan. Renew any time to get your {plan} features back.',
            'icon' => 'ℹ️',
            'priority' => 'high',
        ],
        'subscription_renewed' => [
            'title' => 'Your {plan} plan is renewed',
            'message' => 'Thank you! Your {plan} plan is renewed until {date}.',
            'icon' => '✅',
            'priority' => 'high',
        ],
        'subscription_upgrade' => [
            'title' => 'Subscription Upgraded',
            'message' => 'Your subscription has been upgraded to {plan}. Enjoy premium features!',
            'icon' => '⭐',
            'priority' => 'normal',
        ],
        'payment_successful' => [
            'title' => 'Payment Successful',
            'message' => 'Your payment of {amount} has been processed successfully.',
            'icon' => '💳',
            'priority' => 'normal',
        ],
        'payment_failed' => [
            'title' => 'Payment Failed',
            'message' => 'Your payment of {amount} could not be processed. Please update your payment method.',
            'icon' => '❌',
            'priority' => 'urgent',
        ],
        'account_warning' => [
            'title' => 'Account Warning',
            'message' => '{warning_message}',
            'icon' => '⚠️',
            'priority' => 'urgent',
        ],
        'password_changed' => [
            'title' => 'Password Changed',
            'message' => 'Your password has been successfully changed. If you didn\'t make this change, contact support immediately.',
            'icon' => '🔐',
            'priority' => 'high',
        ],
        'nfc_card_purchased' => [
            'title' => 'NFC Card Order Confirmed',
            'message' => 'Your NFC card order #{order_number} has been confirmed.',
            'icon' => '🛒',
            'priority' => 'normal',
        ],
        'nfc_card_delivered' => [
            'title' => 'NFC Card Delivered',
            'message' => 'Your NFC card #{order_number} has been delivered!',
            'icon' => '📦',
            'priority' => 'normal',
        ],
        'nfc_card_linked' => [
            'title' => 'NFC Card Linked',
            'message' => 'Your NFC card has been successfully linked to your profile.',
            'icon' => '🔗',
            'priority' => 'normal',
        ],
        'nfc_card_activated' => [
            'title' => 'NFC Card Activated',
            'message' => 'Your NFC card is now active and ready to use!',
            'icon' => '✨',
            'priority' => 'normal',
        ],
        'nfc_card_expired' => [
            'title' => 'NFC Card Expired',
            'message' => 'Your NFC card subscription has expired. Renew now to continue using premium features.',
            'icon' => '⏰',
            'priority' => 'high',
        ],
        'app_update' => [
            'title' => 'New Features Available',
            'message' => 'We\'ve released new features! Update now to enjoy the latest improvements.',
            'icon' => '🚀',
            'priority' => 'low',
        ],
        'system_message' => [
            'title' => 'System Message',
            'message' => '{system_message}',
            'icon' => 'ℹ️',
            'priority' => 'normal',
        ],
        'admin_announcement' => [
            'title' => '{announcement_title}',
            'message' => '{announcement_message}',
            'icon' => '📢',
            'priority' => 'normal',
        ],
        'account_created' => [
            'title' => 'Welcome to {company}!',
            'message' => 'Your employee account has been created. Login email: {email}, Temporary password: {temporary_password}. Please change your password after first login.',
            'icon' => '👤',
            'priority' => 'high',
        ],
        'order_rejected' => [
            'title' => 'Order Rejected',
            'message' => 'Your order has been rejected. Reason: {rejection_reason}',
            'icon' => '❌',
            'priority' => 'urgent',
        ],
        'nfc_card_order_created' => [
            'title' => 'NFC Card Order Received',
            'message' => 'Your NFC card order #{nfc_card_id} has been received. Please make payment and upload the payment proof in Card Management.',
            'icon' => '🛒',
            'priority' => 'normal',
        ],
        'nfc_card_payment_proof_uploaded' => [
            'title' => 'Payment Proof Submitted',
            'message' => 'User {user_name} has submitted payment proof for card order #{nfc_card_id}. Please review and verify in the Admin NFC Cards page.',
            'icon' => '💵',
            'priority' => 'high',
        ],
        'nfc_card_payment_verified' => [
            'title' => 'Payment Verified! 🎉',
            'message' => 'Payment for card order #{nfc_card_id} totaling {amount} has been verified by admin. You can NOW start designing your digital profile!',
            'icon' => '✅',
            'priority' => 'high',
        ],
        'nfc_card_payment_rejected' => [
            'title' => 'Payment Proof Rejected',
            'message' => 'Payment proof for card order #{nfc_card_id} was rejected by admin. Reason: {rejection_reason}. Please upload a valid payment proof.',
            'icon' => '❌',
            'priority' => 'urgent',
        ],
        'nfc_card_processing' => [
            'title' => 'Order Being Processed',
            'message' => 'Your card order #{nfc_card_id} is being processed and prepared for shipment. We will notify you once the card has been dispatched.',
            'icon' => '🏭',
            'priority' => 'normal',
        ],
        'nfc_card_shipped' => [
            'title' => 'Card Has Shipped! 🚚',
            'message' => 'Your NFC card #{nfc_card_id} has been shipped via {courier}. Tracking No: {tracking_number}. After physical delivery, please open Card Management and press "I Have Received My Card" to activate.',
            'icon' => '🚚',
            'priority' => 'high',
        ],
        'nfc_card_delivered' => [
            'title' => 'Card Confirmed Received',
            'message' => 'Card order #{order_number} has been confirmed as physically received by the user. Subscription is now active.',
            'icon' => '🟢',
            'priority' => 'normal',
        ],
        'nfc_card_activated' => [
            'title' => 'NFC Card Now Active! ✅',
            'message' => 'Your NFC card #{card_id} has been activated. Your premium subscription is now active for 1 year!',
            'icon' => '✅',
            'priority' => 'high',
        ],
        'nfc_card_cancelled' => [
            'title' => 'Order Cancelled',
            'message' => 'Card order #{nfc_card_id} has been cancelled. Reason: {cancellation_reason}. For any inquiries please contact support.',
            'icon' => '🚫',
            'priority' => 'urgent',
        ],
        'free_plan_deactivated' => [
            'title' => 'Your Free Account Has Ended',
            'message' => 'Your free {trial_days}-day account window has ended. Purchase an NFC card to reactivate your account and keep using your digital business card.',
            'icon' => '⏳',
            'priority' => 'high',
        ],
        'guest_checkout_welcome' => [
            'title' => 'Welcome, {name}! Set your password',
            'message' => 'Your NFC card order is on its way. We created an account for you with this email so you can track the order and manage your digital profile — just set a password to finish setting it up. If you already set it, you can ignore this message.',
            'icon' => '🔑',
            'priority' => 'high',
        ],
    ];

    /**
     * Create a notification for a user
     */
    public function create(User $user, string $type, array $data = [])
    {
        $template = self::TEMPLATES[$type] ?? null;

        if (!$template) {
            throw new \InvalidArgumentException("Invalid notification type: {$type}");
        }

        // Settings → Notifications: "Profile activity" (profile_views) lets the
        // user switch off activity alerts about their public profile. Account,
        // order, payment and security notifications are never optional.
        if (in_array($type, self::PROFILE_ACTIVITY_TYPES, true)
            && !\App\Models\UserNotificationPreference::allows($user, 'profile_views')) {
            return null;
        }

        // Replace placeholders in message
        $message = $this->replacePlaceholders($template['message'], $data);
        $title = $this->replacePlaceholders($template['title'], $data);
        $priority = $data['priority'] ?? $template['priority'];

        $notification = Notification::create([
            'user_id' => $user->id,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'data' => $data,
            'icon' => $data['icon'] ?? $template['icon'],
            'priority' => $priority,
            'action_url' => $data['action_url'] ?? null,
            'action_text' => $data['action_text'] ?? null,
        ]);

        // Mirror important notifications to e-mail (the in-app record above
        // remains the source of truth).
        $this->maybeSendEmail($user, $title, $message, $priority, $data);

        return $notification;
    }

    /**
     * Send an e-mail copy of important notifications.
     *
     * Only high/urgent priority events are e-mailed, so users are alerted to
     * time-sensitive events (payment failures, approvals, rejections, shipping)
     * without flooding their inbox. Delivery failures are logged, never thrown,
     * so a broken mail transport can never block the primary business action.
     */
    private function maybeSendEmail(User $user, string $title, string $message, string $priority, array $data): void
    {
        if (!in_array($priority, ['high', 'urgent'], true)) {
            return;
        }

        if (empty($user->email)) {
            return;
        }

        try {
            $body = $message;
            if (!empty($data['action_url'])) {
                // In-app links are app paths; an e-mail needs the full address.
                $url = (string) $data['action_url'];
                if (str_starts_with($url, '/')) {
                    $url = rtrim((string) config('app.frontend_url'), '/') . $url;
                }
                $body .= "\n\n" . $url;
            }

            \Illuminate\Support\Facades\Mail::raw($body, function ($mail) use ($user, $title) {
                $mail->to($user->email)->subject('[NFC Go] ' . $title);
            });
        } catch (\Throwable $e) {
            \Log::warning('Notification e-mail delivery failed', [
                'user_id' => $user->id,
                'title' => $title,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Create notification for multiple users
     */
    public function createForMultiple(array $userIds, string $type, array $data = [])
    {
        $users = User::whereIn('id', $userIds)->get();
        $notifications = [];

        foreach ($users as $user) {
            $notifications[] = $this->create($user, $type, $data);
        }

        return $notifications;
    }

    /**
     * Broadcast to all users
     */
    public function broadcast(string $type, array $data = [])
    {
        $users = User::all();
        $notifications = [];

        foreach ($users as $user) {
            $notifications[] = $this->create($user, $type, $data);
        }

        return $notifications;
    }

    /**
     * Replace placeholders in text
     */
    private function replacePlaceholders(string $text, array $data)
    {
        foreach ($data as $key => $value) {
            // Convert non-string values to string
            if (is_array($value) || is_object($value)) {
                $value = json_encode($value);
            } elseif (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            } elseif (is_null($value)) {
                $value = '';
            } else {
                $value = (string) $value;
            }
            
            $text = str_replace('{' . $key . '}', $value, $text);
        }

        return $text;
    }

    /**
     * Get user notifications
     */
    public function getUserNotifications(User $user, $limit = 50)
    {
        return $user->notifications()
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get();
    }

    /**
     * Get unread count
     */
    public function getUnreadCount(User $user)
    {
        return $user->notifications()
            ->where('is_read', false)
            ->count();
    }

    /**
     * Mark as read
     */
    public function markAsRead(Notification $notification)
    {
        $notification->markAsRead();
    }

    /**
     * Mark all as read
     */
    public function markAllAsRead(User $user)
    {
        $user->notifications()
            ->where('is_read', false)
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);
    }

    /**
     * Delete notification
     */
    public function delete(Notification $notification)
    {
        $notification->delete();
    }

    /**
     * Delete old notifications
     */
    public function deleteOldNotifications($days = 30)
    {
        Notification::where('created_at', '<', now()->subDays($days))
            ->where('is_read', true)
            ->delete();
    }
}
