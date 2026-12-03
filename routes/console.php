<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('observe:evaluate-alerts')->everyMinute()->withoutOverlapping();
Schedule::command('observe:prune')->dailyAt('03:15');
