<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('donations:expire')->everyMinute()->withoutOverlapping(5);
