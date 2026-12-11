<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        $schedule->command('accounts:delete-expired-frozen')->dailyAt('03:00');
        $schedule->command('complaints:cleanup-orphan-media')->dailyAt('03:30');
        $schedule->command('complaints:auto-close-resolved')->dailyAt('04:00');
        // Süresi dolan giriş anahtarları (30 gün + 1 gün) veritabanında birikmesin.
        $schedule->command('sanctum:prune-expired --hours=24')->dailyAt('04:30');
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
