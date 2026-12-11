<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->command('clinic:remind-upcoming')
            ->everyFiveMinutes()
            ->withoutOverlapping()
            ->timezone(config('app.timezone'));
        $schedule->command('clinic:daily-summary')
            ->dailyAt('07:30')
            ->withoutOverlapping()
            ->timezone(config('app.timezone'));
        $schedule->command('clinic:prune-notifications')
            ->dailyAt('03:00')
            ->withoutOverlapping()
            ->timezone(config('app.timezone'));
    })
    ->withMiddleware(function (Middleware $middleware) {
        //
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
