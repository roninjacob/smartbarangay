<?php

namespace App\Support;

use App\Models\Reservation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** The requests expected on one day, sorted by PrintQueue into what to print now, what is printed and what can wait. */
final readonly class PrintDay
{
    public const MAIN = 'main';

    public const PRINTED = 'printed';

    public const OTHERS = 'others';

    /** @param  Collection<int, array{reservation: Reservation, group: string, block: ?string, why: ?string}>  $rows */
    public function __construct(public CarbonImmutable $date, private Collection $rows) {}

    /** Residents who will come and whose certificate is not printed yet. */
    public function main(): Collection
    {
        return $this->group(self::MAIN);
    }

    /** The part of the main list that can be printed now; the rest needs something fixed first. */
    public function toPrint(): Collection
    {
        return $this->main()->whereNull('block')->values();
    }

    public function printed(): Collection
    {
        return $this->group(self::PRINTED);
    }

    public function others(): Collection
    {
        return $this->group(self::OTHERS);
    }

    private function group(string $group): Collection
    {
        return $this->rows->where('group', $group)->values();
    }
}
