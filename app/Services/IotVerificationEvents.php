<?php

namespace App\Services;

use App\Models\IotDevice;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Isang verification result bawat scanner, shared ng modal ni admin at ng LEDs/OLED ng scanner. Takbo: opened (scan) ->
 * pickup (may live na admin) -> reviewing (bukas ang modal) -> released (na-acknowledge, na-record o napalitan) o
 * expired. Kapag walang live na admin, "standalone" ito sa scanner. Display lang: walang ibinibigay na permiso at
 * walang ginagawang transaction. Naka-lock ang device row kapag binabago.
 */
class IotVerificationEvents
{
    public const HOLD_REASONS = ['pickup', 'review'];

    private function key(string $device): string
    {
        return 'iot-verification:'.$device;
    }

    private function eventKey(string $event): string
    {
        return 'iot-verification-event:'.$event;
    }

    private function seconds(string $name): int
    {
        return (int) config('iot.result.'.$name);
    }

    private function nowMs(): int
    {
        return (int) now()->getTimestampMs();
    }

    private function ttl(): int
    {
        return $this->seconds('max_hold_seconds') + 120;
    }

    /** Kasalukuyang event ng device. */
    public function current(string $device): ?array
    {
        $entry = Cache::get($this->key($device));

        return is_array($entry) && is_string($entry['event_id'] ?? null) ? $entry : null;
    }

    private function save(string $device, array $entry): void
    {
        Cache::put($this->key($device), $entry, $this->ttl());
        Cache::put($this->eventKey($entry['event_id']), $device, $this->ttl());
    }

    private function expired(array $entry, int $now): bool
    {
        return $now >= $entry['opened_ms'] + $this->seconds('max_hold_seconds') * 1000
            || ($entry['review_until_ms'] !== null && $now > $entry['review_until_ms']);
    }

    /** True kapag may nagre-review pa ng event. */
    public function underReview(?array $entry): bool
    {
        $now = $this->nowMs();

        return $entry !== null && $entry['released'] === null && $entry['review_until_ms'] !== null
            && ! $this->expired($entry, $now);
    }

    /** May bagong event galing sa scan. Hindi pinapalitan ng susunod na scan ang nire-review pa. */
    public function opened(string $device, string $event, bool $valid, string $outcome): bool
    {
        if ($this->underReview($this->current($device))) {
            return false;
        }
        $this->save($device, ['event_id' => $event, 'valid' => $valid, 'outcome' => $outcome,
            'opened_ms' => $this->nowMs(), 'review_until_ms' => null, 'session' => null,
            'result' => null, 'released' => null, 'released_ms' => null]);

        return true;
    }

    /** Natanggap ng browser ni admin ang event: sinisimulan ang review lease. */
    public function reviewing(string $device, string $event, string $session, ?array $result): void
    {
        $entry = $this->current($device);
        if (! $entry || $entry['event_id'] !== $event || $entry['released'] !== null || $this->expired($entry, $this->nowMs())) {
            return;
        }
        $entry['session'] = $session;
        $entry['result'] = $result;
        $entry['review_until_ms'] = $this->leaseEnd($entry);
        $this->save($device, $entry);
    }

    private function leaseEnd(array $entry): int
    {
        return min($this->nowMs() + $this->seconds('review_lease_seconds') * 1000,
            $entry['opened_ms'] + $this->seconds('max_hold_seconds') * 1000);
    }

    /** Bukas pa ang modal: nire-renew ang lease para sa event at session na ito lang. */
    public function renew(string $device, string $event, string $session): void
    {
        $entry = $this->current($device);
        if ($entry && $entry['event_id'] === $event && $entry['session'] === $session && $this->underReview($entry)) {
            $entry['review_until_ms'] = $this->leaseEnd($entry);
            $this->save($device, $entry);
        }
    }

    /**
     * Inilalabas ang isang event. Walang binabago ang duplicate, luma o ibang acknowledgment, kaya hindi mabubura ng
     * luma ang mas bagong result.
     */
    public function acknowledge(string $device, string $event, string $session, string $how = 'acknowledged'): bool
    {
        $entry = $this->current($device);
        if (! $entry || $entry['event_id'] !== $event || $entry['released'] !== null
            || ($entry['session'] !== null && $entry['session'] !== $session)) {
            return false;
        }
        $entry['released'] = $how;
        $entry['released_ms'] = $this->nowMs();
        $this->save($device, $entry);

        return true;
    }

    /** May na-record na check-in para sa event. Display lang; naka-commit na ang check-in. */
    public function recorded(string $event, string $session): void
    {
        $device = Cache::get($this->eventKey($event));
        if (! is_string($device)) {
            return;
        }
        DB::transaction(function () use ($device, $event, $session) {
            IotDevice::lockForUpdate()->find($device);
            $this->acknowledge($device, $event, $session, 'recorded');
        }, 3);
    }

    /** Ano ang dapat ipakita ng scanner para sa huling result. Walang personal na data. */
    public function forDevice(string $device, bool $adminLive): ?array
    {
        $entry = $this->current($device);
        if (! $entry) {
            return null;
        }
        $now = $this->nowMs();
        $reason = match (true) {
            $entry['released'] === 'recorded' => 'recorded',
            $entry['released'] !== null => 'released',
            $this->expired($entry, $now) => 'expired',
            $entry['review_until_ms'] !== null => 'review',
            $adminLive && $now < $entry['opened_ms'] + $this->seconds('pickup_seconds') * 1000 => 'pickup',
            default => 'standalone',
        };
        $ageMs = max(0, $now - ($entry['released_ms'] ?? $entry['opened_ms']));

        return ['event_id' => $entry['event_id'], 'hold' => in_array($reason, self::HOLD_REASONS, true),
            'reason' => $reason, 'age_ms' => $ageMs];
    }

    /** Ang result na nire-review pa ng session ni admin, para sa page na ni-refresh o nag-reconnect. */
    public function activeFor(string $device, string $session): ?array
    {
        $entry = $this->current($device);
        if (! $this->underReview($entry) || $entry['session'] !== $session || ! is_array($entry['result'])) {
            return null;
        }

        return ['event_id' => $entry['event_id'], 'result' => $entry['result']];
    }
}
