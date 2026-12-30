<?php

use App\Services\EvaluationDeadlineManager;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('evaluations:expire-deadlines', function (EvaluationDeadlineManager $deadlines) {
    $count = $deadlines->processExpired();
    $this->info("Processed {$count} expired evaluation deadline(s).");
})->purpose('Submit or finalize evaluations whose deadlines have expired');

Schedule::command('evaluations:expire-deadlines')->everyMinute()->withoutOverlapping();
