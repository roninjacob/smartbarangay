<?php

namespace App\Console\Commands;

use App\Services\OfficeHoursSessions;
use Illuminate\Console\Command;

/**
 * Tumatakbo araw-araw ng 00:30 (Manila time). Dinadagdag ang kulang na office-hours sessions sa booking window. Hindi
 * ginagalaw ang existing sessions, closed days at gawang-kamay na slots, kaya ligtas ulitin. Walang audit row
 * (kailangan ng admin doon), bilang lang ang ipinapakita.
 */
class SyncOfficeHours extends Command
{
    protected $signature = 'smartbarangay:sync-office-hours';

    protected $description = 'Add missing office-hours sessions for the booking window';

    /** Ginagawa ang kulang na sessions at ipinapakita kung ilan ang nadagdag. */
    public function handle(OfficeHoursSessions $sessions): int
    {
        $counts = $sessions->fill();
        $this->info('Sessions added: '.$counts['created']);

        return self::SUCCESS;
    }
}
