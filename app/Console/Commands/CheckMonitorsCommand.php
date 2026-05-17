<?php

namespace App\Console\Commands;

use App\Jobs\CheckMonitorJob;
use App\Models\Monitor;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

class CheckMonitorsCommand extends Command
{
    protected $signature = 'monitors:check';

    protected $description = 'Dispatch check jobs for all monitors that are due for their next check';

    public function handle(): int
    {
        $dispatched = 0;

        Monitor::due()->chunkById(100, function (Collection $monitors) use (&$dispatched) {
            $monitors->each(fn (Monitor $monitor) => CheckMonitorJob::dispatch($monitor));
            $dispatched += $monitors->count();
        });

        $this->info("Dispatched {$dispatched} monitor check(s).");

        return self::SUCCESS;
    }
}
