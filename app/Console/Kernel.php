<?php

namespace App\Console;

use App\Jobs\Sms\ScheduleBirthdayMessages;
use App\Jobs\Sms\ScheduleBroadcasts;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        //
    ];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        $schedule->call( new ScheduleBroadcasts )->everyMinute();

        $schedule->command('sms:schedule-birthday-messages')
            ->daily()
            ->appendOutputTo(storage_path('logs/birthday-messages.log'));

        $schedule->command('engagement:send-weekly-reengagement')
            ->weeklyOn(2, '09:00')
            ->appendOutputTo(storage_path('logs/weekly-reengagement-emails.log'));

        $schedule->command('activitylog:clean --force')->daily();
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
