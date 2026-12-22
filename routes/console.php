<?php

use Illuminate\Support\Facades\Schedule;

// Runs every minute; withoutOverlapping() stops two purges running at the same time.
Schedule::command('files:purge-expired')->everyMinute()->withoutOverlapping();
