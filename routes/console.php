<?php

use Illuminate\Support\Facades\Schedule;

// Release unconfirmed group blocks and mark no-shows each night.
Schedule::command('hotel:nightly')->dailyAt('03:00');

// Pull OTA calendars every half hour (iCal is a polling format; this is how fresh it can be).
Schedule::command('hotel:sync-ical')->everyThirtyMinutes()->withoutOverlapping();
