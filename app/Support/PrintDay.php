<?php

namespace App\Support;

use App\Models\Reservation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Mga request na inaasahan sa isang araw, hinati ng PrintQueue sa ipi-print ngayon, na-print na, at puwedeng maghintay.
 */
final readonly class PrintDay
{
    public const MAIN = 'main';

    public const PRINTED = 'printed';

    public const OTHERS = 'others';

    /** @param  Collection<int, array{reservation: Reservation, group: string, block: ?string, why: ?string}>  $rows */
    public function __construct(public CarbonImmutable $date, private Collection $rows) {}

    /** Residents na darating at hindi pa na-print ang certificate. */
    public function main(): Collection
    {
        return $this->group(self::MAIN);
    }

    /** Bahagi ng main list na puwede nang i-print; ang iba ay may kailangang ayusin muna. */
    public function toPrint(): Collection
    {
        return $this->main()->whereNull('block')->values();
    }

    /** Mga na-print na para sa araw na ito. */
    public function printed(): Collection
    {
        return $this->group(self::PRINTED);
    }

    /** Mga hindi darating o puwedeng maghintay. */
    public function others(): Collection
    {
        return $this->group(self::OTHERS);
    }

    private function group(string $group): Collection
    {
        return $this->rows->where('group', $group)->values();
    }
}
