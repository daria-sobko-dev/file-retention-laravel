<?php

use Illuminate\Support\Facades\Schedule;

// Runs every minute. withoutOverlapping(10): no two purges at once, and if a run crashes
// its lock expires after 10 minutes instead of the default 24 hours (which would stop purging for a day).
Schedule::command('files:purge-expired')->everyMinute()->withoutOverlapping(10);
