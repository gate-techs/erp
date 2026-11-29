<?php

namespace Modules\Settings\Services;

use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Modules\Settings\Repositories\Contracts\PushSubscriptionRepositoryInterface;
use Modules\Settings\Services\Contracts\PushNotificationServiceInterface;

class PushNotificationService implements PushNotificationServiceInterface
{
    public function __construct(
        private readonly PushSubscriptionRepositoryInterface $repository
    ) {}

    public function sendToUsers(array $userIds, array $payload): array
    {
        $subscriptions = $this->repository->forUsers($userIds);
        $publicKey = (string) config('services.vapid.public_key');
        $privateKey = (string) config('services.vapid.private_key');
        $subject = (string) config('services.vapid.subject');

        if ($subscriptions->isEmpty()) {
            return ['sent' => 0, 'failed' => 0, 'skipped' => count($userIds)];
        }

        if ($publicKey === '' || $privateKey === '' || $subject === '') {
            Log::warning('Web Push skipped because VAPID configuration is incomplete.');

            return ['sent' => 0, 'failed' => 0, 'skipped' => $subscriptions->count()];
        }

        try {
            $webPush = new WebPush([
                'VAPID' => [
                    'subject' => $subject,
                    'publicKey' => $publicKey,
                    'privateKey' => $privateKey,
                ],
            ]);

            foreach ($subscriptions as $subscription) {
                $userLocale = ($subscription->user?->locale ?? 'ar') === 'en' ? 'en' : 'ar';
                $title = $payload['title_' . $userLocale] ?: ($payload['title_ar'] ?? '');
                $body = $payload['message_' . $userLocale] ?: ($payload['message_ar'] ?? '');

                $message = json_encode([
                    'title' => $title,
                    'body' => $body,
                    'title_ar' => $payload['title_ar'] ?? $title,
                    'title_en' => $payload['title_en'] ?? $title,
                    'message_ar' => $payload['message_ar'] ?? $body,
                    'message_en' => $payload['message_en'] ?? $body,
                    'action_url' => $payload['action_url'] ?? '/portal/dashboard',
                ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

                $webPush->queueNotification(
                    Subscription::create([
                        'endpoint' => $subscription->endpoint,
                        'keys' => [
                            'p256dh' => $subscription->public_key,
                            'auth' => $subscription->auth_token,
                        ],
                        'contentEncoding' => $subscription->content_encoding ?: 'aes128gcm',
                    ]),
                    $message,
                    ['TTL' => 3600]
                );
            }

            $sent = 0;
            $failed = 0;
            foreach ($webPush->flush() as $report) {
                if ($report->isSuccess()) {
                    $sent++;
                } else {
                    $failed++;
                    if ($report->isSubscriptionExpired()) {
                        $this->repository->deleteByEndpointHash(hash('sha256', $report->getEndpoint()));
                    }

                    Log::warning('Web Push delivery failed.', [
                        'endpoint' => $report->getEndpoint(),
                        'reason' => $report->getReason(),
                    ]);
                }
            }

            return ['sent' => $sent, 'failed' => $failed, 'skipped' => 0];
        } catch (\Throwable $exception) {
            Log::error('Web Push delivery exception.', [
                'message' => $exception->getMessage(),
                'user_ids' => $userIds,
            ]);

            return ['sent' => 0, 'failed' => $subscriptions->count(), 'skipped' => 0];
        }
    }
}
