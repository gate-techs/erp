<?php

namespace Modules\Settings\Services\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface NotificationServiceInterface
{
    public function getUserNotifications(int $userId): LengthAwarePaginator;

    /** Unread count and latest notifications for the navbar bell. */
    public function getBellData(int $userId, int $limit = 10): array;

    /** Mark one of the user's notifications as read, or all of them when no id is given. */
    public function markAsRead(int $userId, ?string $notificationId = null): void;

    public function getBroadcastData(array $filters): array;

    public function sendBroadcast(array $data, int $createdBy): array;

    public function sendTemplateNotification(
        string $templateCode,
        array $variables = [],
        mixed $recipients = [],
        ?string $actionUrl = null
    ): array;
}

