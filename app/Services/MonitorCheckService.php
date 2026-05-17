<?php

namespace App\Services;

use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Notifications\MonitorDownNotification;
use App\Notifications\MonitorUpNotification;
use Illuminate\Support\Facades\Http;
use Throwable;

class MonitorCheckService
{
    public function check(Monitor $monitor): MonitorCheck
    {
        [$statusCode, $responseTimeMs, $isUp] = $this->ping($monitor->url);

        $check = MonitorCheck::create([
            'monitor_id' => $monitor->id,
            'status_code' => $statusCode,
            'response_time_ms' => $responseTimeMs,
            'is_up' => $isUp,
            'checked_at' => now(),
        ]);

        $this->updateMonitorStatus($monitor, $isUp);

        return $check;
    }

    private function ping(string $url): array
    {
        $startTime = microtime(true);

        try {
            $response = Http::timeout(config('uptime.ping_timeout'))
                ->withoutRedirecting()
                ->withUserAgent('Mozilla/5.0 (compatible; UptimeMonitor/1.0)')
                ->get($url);

            $responseTimeMs = (int) ((microtime(true) - $startTime) * 1000);
            $statusCode = $response->status();

            // 2xx and 3xx are considered up
            $isUp = $statusCode >= 200 && $statusCode < 400;

            return [$statusCode, $responseTimeMs, $isUp];
        } catch (Throwable) {
            return [0, null, false];
        }
    }

    private function updateMonitorStatus(Monitor $monitor, bool $isUp): void
    {
        $previousStatus = $monitor->status;

        if ($isUp) {
            $monitor->update([
                'status' => 'up',
                'consecutive_failures' => 0,
                'last_checked_at' => now(),
            ]);

            if ($previousStatus === 'down') {
                $this->sendNotification($monitor, 'up');
            }

            return;
        }

        $failures = $monitor->consecutive_failures + 1;
        $reachedThreshold = $failures >= $monitor->threshold;
        $newStatus = $reachedThreshold ? 'down' : $monitor->status;

        $monitor->update([
            'consecutive_failures' => $failures,
            'status' => $newStatus,
            'last_checked_at' => now(),
        ]);

        // Notify only once when threshold is first crossed
        if ($reachedThreshold && $previousStatus !== 'down') {
            $this->sendNotification($monitor, 'down');
        }
    }

    private function sendNotification(Monitor $monitor, string $event): void
    {
        $notification = $event === 'down'
            ? new MonitorDownNotification($monitor)
            : new MonitorUpNotification($monitor);

        $monitor->user->notify($notification);
    }
}
