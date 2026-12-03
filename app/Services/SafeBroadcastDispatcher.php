<?php

namespace App\Services;

use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;

class SafeBroadcastDispatcher
{
    public function dispatch(ShouldBroadcastNow $event, ?string $connection = null): void
    {
        $deliver = static function () use ($event): void {
            try {
                Event::dispatch($event);
            } catch (\Throwable $exception) {
                // Transport messages may contain request URLs or signed parameters.
                Log::warning('Realtime broadcast failed; persisted data remains available over HTTP.', [
                    'event' => $event::class,
                    'exception' => $exception::class,
                ]);
            }
        };

        $database = DB::connection($connection);
        if ($database->transactionLevel() > 0) {
            $database->afterCommit($deliver);
        } else {
            $deliver();
        }
    }
}
