<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('fuel-discounts:expire-requests', function () {
    $expiredCount = DB::table('request_for_discount')
        ->where('is_expire', false)
        ->where('expires_at', '<=', now())
        ->update([
            'is_expire' => true,
            'expired_at' => DB::raw('expires_at'),
        ]);

    $this->info("Expired {$expiredCount} fuel discount requests.");
})->purpose('Mark expired fuel discount requests');

Schedule::command('fuel-discounts:expire-requests')->everyMinute();
