<?php

namespace App\Console\Commands;

use App\Services\IcalService;
use App\Support\Tenant;
use Illuminate\Console\Command;

class SyncIcalCommand extends Command
{
    protected $signature = 'hotel:sync-ical';

    protected $description = 'Pull the booking calendars of every channel that has a calendar link';

    public function handle(): int
    {
        Tenant::eachHotel(function ($hotel) {
            $s = IcalService::syncAll();
            $this->line($hotel->name.': '.$s['feeds'].' calendar(s), '.$s['errors'].' error(s)');
        });

        return self::SUCCESS;
    }
}
