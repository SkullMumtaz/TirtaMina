<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('devices:check-offline')->everyMinute();
Schedule::command('commands:timeout')->everyMinute();
Schedule::command('readings:aggregate-hourly')->hourlyAt(5);
Schedule::command('readings:prune --days=30')->dailyAt('02:30');
