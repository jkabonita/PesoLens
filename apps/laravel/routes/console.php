<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('sahod:refresh')->weeklyOn(2, '08:00')->timezone('Asia/Manila')->withoutOverlapping(20);
Schedule::command('pesolens:refresh')->weeklyOn(2, '08:00')->timezone('Asia/Manila')->withoutOverlapping(20);
Schedule::command('pesolens:refresh --fx')->weekdays()->at('10:30')->timezone('Asia/Manila')->withoutOverlapping(20);
Schedule::command('pesolens:refresh --news')->dailyAt('08:15')->timezone('Asia/Manila')->withoutOverlapping(20);
Schedule::command('pesolens:refresh-brandmarks')->weeklyOn(2, '08:20')->timezone('Asia/Manila')->withoutOverlapping(15);
