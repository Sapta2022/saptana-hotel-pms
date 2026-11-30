<?php

namespace App\Console\Commands;

use App\Models\MessageLog;
use App\Models\Reservation;
use App\Services\BookingService;
use App\Services\Messenger;
use App\Support\Tenant;
use Illuminate\Console\Command;

/** Runs once a night for every hotel (see routes/console.php). Later phases add their own steps. */
class NightlyCommand extends Command
{
    protected $signature = 'hotel:nightly';

    protected $description = 'Arrival reminders, release unpaid holds, and the other nightly chores';

    public function handle(): int
    {
        Tenant::eachHotel(function ($hotel) {
            $this->info('Hotel: '.$hotel->name);

            // 1. Day-before reminders (once per booking)
            $sent = 0;
            Reservation::query()->with('guest')->where('status', 'confirmed')->where('check_in', today()->addDay()->toDateString())->get()
                ->each(function ($res) use (&$sent) {
                    if (MessageLog::query()->where('reservation_id', $res->id)->where('template', 'reminder')->exists()) {
                        return;
                    }
                    $sent += count(Messenger::send('reminder', $res));
                });
            $this->line("  reminders: $sent");

            // 2. Release unpaid online bookings so the rooms can be sold again
            $released = 0;
            Reservation::query()->where('status', 'pending')->whereIn('payment_mode', ['online', 'advance_online'])
                ->where('created_at', '<', now()->subHours((int) config('hotel.pending_hold_hours', 24)))->get()
                ->each(function ($res) use (&$released) {
                    BookingService::cancel($res, 'Payment not received in time');
                    $released++;
                });
            $this->line("  released holds: $released");

            // 3. Form C: warn the manager about foreign guests whose 24 hours are nearly up
            $due = Reservation::query()->where('form_c_status', 'pending')->where('form_c_due_at', '<', now()->addHours(6))->count();
            if ($due) {
                \App\Support\Activity::notify('Form C overdue or due soon', $due.' foreign guest(s) need Form C filed', '/admin/form-c', 'manager');
            }
            $this->line("  form C due soon: $due");

            // 4. Housekeeping: stay-over cleaning and any dirty room without a task, ready for the morning shift
            $planned = \App\Services\HousekeepingService::planDay();
            $this->line("  housekeeping tasks planned: $planned");

            // 5. Group blocks whose release date has come: unused rooms go back on sale
            $groups = \App\Services\GroupBlockService::releaseDue();
            $this->line("  group blocks released: $groups");

            // 6. Tell the channel manager what is left for the next 90 days (a safety net behind the instant pushes)
            if (\App\Services\ChannelManager::active()) {
                [$st, $detail] = \App\Services\ChannelManager::pushAll();
                $this->line("  channel push: $st");
            }

            foreach (config('hotel.nightly_hooks', []) as $hook) {
                app($hook)->run($hotel);
            }
        });

        return self::SUCCESS;
    }
}
