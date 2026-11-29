<?php

namespace App\Observers;

use App\Events\NotificationsChanged;
use App\Models\Notification;
use App\Services\SafeBroadcastDispatcher;

class NotificationObserver
{
    public function created(Notification $notification): void
    {
        $this->publish($notification, 'created');
    }

    public function updated(Notification $notification): void
    {
        $this->publish($notification, 'updated');
    }

    public function deleted(Notification $notification): void
    {
        $this->publish($notification, 'deleted');
    }

    private function publish(Notification $notification, string $change): void
    {
        app(SafeBroadcastDispatcher::class)->dispatch(new NotificationsChanged(
            (int) $notification->user_id, $change, (int) $notification->id,
        ), $notification->getConnectionName());
    }
}
