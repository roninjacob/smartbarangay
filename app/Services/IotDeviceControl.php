<?php

namespace App\Services;

use App\Models\IotDevice;
use App\Models\IotDeviceCommand;
use App\Models\IotDeviceState;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Software control ng scanner: enable/disable at restart. Ang gusto ay ang pinakabagong set_enabled command (default
 * enabled). Ang totoo ay ang sinasabi ng scanner sa signed heartbeat. Sa status response nakakarating ang commands;
 * walang ginagawa batay lang sa salita ng server. Naka-lock ang device row sa bawat palit, kaya hindi nagsasabay ang
 * admin, heartbeat at reconciliation.
 */
class IotDeviceControl
{
    public const RESTART_DELIVERY_SECONDS = 60;

    // Pagkatapos i-acknowledge ng scanner ang restart, dapat may bagong boot sa loob ng ganitong oras.
    public const RESTART_COMPLETION_SECONDS = 90;

    /** Ang gustong state ng scanner (enabled at restart). */
    public function desired(string $device): array
    {
        $latest = IotDeviceCommand::where('device_id', $device)->where('type', IotDeviceCommand::SET_ENABLED)
            ->orderByDesc('revision')->first();

        return ['revision' => $latest?->revision ?? 0, 'enabled' => $latest?->enabled ?? true];
    }

    private function nextRevision(string $device): int
    {
        return (int) IotDeviceCommand::where('device_id', $device)->max('revision') + 1;
    }

    private function create(IotDevice $device, User $admin, string $type, ?bool $enabled, ?\DateTimeInterface $expires): IotDeviceCommand
    {
        $command = new IotDeviceCommand;
        $command->forceFill(['id' => (string) Str::uuid(), 'device_id' => $device->id, 'revision' => $this->nextRevision($device->id),
            'type' => $type, 'enabled' => $enabled, 'status' => IotDeviceCommand::PENDING, 'admin_id' => $admin->id,
            'expires_at' => $expires])->save();
        app(IotTelemetry::class)->record($device->id, 'control_requested',
            ['action' => $type === IotDeviceCommand::RESTART ? 'restart' : ($enabled ? 'enable' : 'disable'), 'revision' => $command->revision]);

        return $command;
    }

    /** Hinihiling na i-ON o i-OFF ang scanner. Walang bagong command kapag pareho na ang gusto. */
    public function setEnabled(string $deviceId, User $admin, bool $enabled): IotDeviceCommand
    {
        return DB::transaction(function () use ($deviceId, $admin, $enabled) {
            $device = IotDevice::lockForUpdate()->findOrFail($deviceId);
            abort_if($device->revoked_at, 409);
            $latest = IotDeviceCommand::where('device_id', $device->id)->where('type', IotDeviceCommand::SET_ENABLED)
                ->orderByDesc('revision')->first();
            if ($latest && $latest->enabled === $enabled) {
                return $latest;
            }
            // Pinapalitan ng mas bagong gusto ang lumang hindi pa na-apply.
            IotDeviceCommand::where('device_id', $device->id)->where('type', IotDeviceCommand::SET_ENABLED)
                ->whereIn('status', [IotDeviceCommand::PENDING, IotDeviceCommand::DELIVERED])
                ->update(['status' => IotDeviceCommand::SUPERSEDED, 'completed_at' => now('UTC')]);

            return $this->create($device, $admin, IotDeviceCommand::SET_ENABLED, $enabled, null);
        }, 3);
    }

    /** Hinihiling ang isang restart. Habang may bukas na restart, iyon din ang ibinabalik. */
    public function restart(string $deviceId, User $admin): IotDeviceCommand
    {
        return DB::transaction(function () use ($deviceId, $admin) {
            $device = IotDevice::lockForUpdate()->findOrFail($deviceId);
            abort_if($device->revoked_at, 409);
            $this->expire($device->id);
            $open = IotDeviceCommand::where('device_id', $device->id)->where('type', IotDeviceCommand::RESTART)
                ->whereIn('status', IotDeviceCommand::OPEN)->orderByDesc('revision')->first();

            return $open ?? $this->create($device, $admin, IotDeviceCommand::RESTART, null,
                now('UTC')->addSeconds(self::RESTART_DELIVERY_SECONDS));
        }, 3);
    }

    /** Isinasara ang restarts na hindi na-deliver o walang sumunod na bagong boot. */
    private function expire(string $device): void
    {
        IotDeviceCommand::where('device_id', $device)->where('type', IotDeviceCommand::RESTART)
            ->whereIn('status', [IotDeviceCommand::PENDING, IotDeviceCommand::DELIVERED])->where('expires_at', '<=', now('UTC'))
            ->update(['status' => IotDeviceCommand::EXPIRED, 'result' => 'not_acknowledged', 'completed_at' => now('UTC')]);
        IotDeviceCommand::where('device_id', $device)->where('type', IotDeviceCommand::RESTART)
            ->where('status', IotDeviceCommand::RESTARTING)->where('acknowledged_at', '<=', now('UTC')->subSeconds(self::RESTART_COMPLETION_SECONDS))
            ->update(['status' => IotDeviceCommand::FAILED, 'result' => 'no_new_boot_observed', 'completed_at' => now('UTC')]);
    }

    /**
     * Tinutugma sa signed heartbeat at ibinabalik ang dapat i-apply ng scanner. Tinatawag ng status endpoint habang
     * naka-lock ang device. Ang $previousBoot ay ang boot bago ang heartbeat na ito.
     */
    public function heartbeat(IotDevice $device, ?string $previousBoot, string $boot, array $telemetry): array
    {
        $this->expire($device->id);
        $now = now('UTC');
        if (array_key_exists('control_revision', $telemetry)) {
            $reported = (int) $telemetry['control_revision'];
            $enabled = ($telemetry['scanner_enabled'] ?? 1) === 1;
            IotDeviceCommand::where('device_id', $device->id)->where('type', IotDeviceCommand::SET_ENABLED)
                ->whereIn('status', [IotDeviceCommand::PENDING, IotDeviceCommand::DELIVERED])->where('revision', '<=', $reported)
                ->get()->each(function (IotDeviceCommand $command) use ($reported, $enabled, $now, $device) {
                    $applied = $command->revision === $reported && $command->enabled === $enabled;
                    $command->forceFill(['status' => $applied ? IotDeviceCommand::APPLIED : IotDeviceCommand::SUPERSEDED,
                        'acknowledged_at' => $now, 'completed_at' => $now])->save();
                    if ($applied) {
                        app(IotTelemetry::class)->record($device->id, $enabled ? 'scanner_enabled' : 'scanner_disabled', ['revision' => $command->revision]);
                    }
                });
        }
        if (array_key_exists('restart_revision', $telemetry)) {
            IotDeviceCommand::where('device_id', $device->id)->where('type', IotDeviceCommand::RESTART)
                ->whereIn('status', [IotDeviceCommand::PENDING, IotDeviceCommand::DELIVERED])->where('revision', (int) $telemetry['restart_revision'])
                ->update(['status' => IotDeviceCommand::RESTARTING, 'acknowledged_at' => $now, 'boot_id' => $boot]);
        }
        // Tapos lang ang restart kapag ibang boot na ang nag-report pagkatapos ng acknowledgment.
        IotDeviceCommand::where('device_id', $device->id)->where('type', IotDeviceCommand::RESTART)
            ->where('status', IotDeviceCommand::RESTARTING)->where('boot_id', '!=', $boot)->get()
            ->each(function (IotDeviceCommand $command) use ($now, $device, $telemetry) {
                $command->forceFill(['status' => IotDeviceCommand::APPLIED, 'result' => 'new_boot_observed', 'completed_at' => $now])->save();
                app(IotTelemetry::class)->record($device->id, 'restart_confirmed', ['revision' => $command->revision, 'reset' => $telemetry['reset'] ?? null]);
            });

        $desired = $this->desired($device->id);
        $restart = IotDeviceCommand::where('device_id', $device->id)->where('type', IotDeviceCommand::RESTART)
            ->whereIn('status', [IotDeviceCommand::PENDING, IotDeviceCommand::DELIVERED])->orderByDesc('revision')->first();
        IotDeviceCommand::where('device_id', $device->id)->where('status', IotDeviceCommand::PENDING)
            ->where('revision', '<=', max($desired['revision'], $restart?->revision ?? 0))
            ->update(['status' => IotDeviceCommand::DELIVERED, 'delivered_at' => $now]);

        return ['revision' => $desired['revision'], 'enabled' => $desired['enabled'], 'restart' => $restart?->revision];
    }

    /** Para sa dashboard: gusto vs na-acknowledge na state, bukas na commands at recent history. */
    public function report(string $device, ?IotDeviceState $state): array
    {
        $this->expire($device);
        $telemetry = $state?->telemetry ?? [];
        $supported = is_array($telemetry) && array_key_exists('control_revision', $telemetry);
        $desired = $this->desired($device);
        $commands = IotDeviceCommand::where('device_id', $device)->orderByDesc('revision')->limit(6)
            ->get(['id', 'revision', 'type', 'enabled', 'status', 'result', 'created_at', 'acknowledged_at', 'completed_at']);

        return [
            'supported' => $supported,
            'desired' => $desired,
            'actual' => $supported ? ['revision' => (int) $telemetry['control_revision'], 'enabled' => ($telemetry['scanner_enabled'] ?? 1) === 1] : null,
            'commands' => $commands->map(fn (IotDeviceCommand $command) => [
                'id' => $command->id, 'revision' => $command->revision, 'type' => $command->type, 'enabled' => $command->enabled,
                'status' => $command->status, 'result' => $command->result,
                'created_at' => $command->created_at?->toIso8601String(), 'completed_at' => $command->completed_at?->toIso8601String(),
                'latency_ms' => $command->acknowledged_at && $command->created_at
                    ? max(0, $command->acknowledged_at->getTimestampMs() - $command->created_at->getTimestampMs()) : null,
            ])->all(),
        ];
    }
}
