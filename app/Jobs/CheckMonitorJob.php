<?php

namespace App\Jobs;

use App\Models\Monitor;
use App\Services\MonitorCheckService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class CheckMonitorJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(private readonly Monitor $monitor) {}

    public function handle(MonitorCheckService $service): void
    {
        $service->check($this->monitor);
    }
}
