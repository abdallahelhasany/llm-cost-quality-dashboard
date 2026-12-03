<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('alerts:evaluate')->everyFiveMinutes()->withoutOverlapping();
