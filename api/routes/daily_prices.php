<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('costbd:refresh-prices --scheduled')
    ->cron('* 2 * * *')->timezone('Asia/Dhaka')->withoutOverlapping(3);
