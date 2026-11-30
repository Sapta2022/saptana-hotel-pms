<?php

use Illuminate\Support\Facades\Schedule;

// Release unconfirmed group blocks and mark no-shows each night.
Schedule::command('hotel:nightly')->dailyAt('03:00');
