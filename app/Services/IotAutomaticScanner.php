<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\IotDevice;
use App\Models\IotDeviceScanEvent;
use App\Models\IotDeviceState;
use App\Models\IotScannerPairing;
use App\Models\QrTicket;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Automatic na scanner: tumatanggap ng status, scans at preview frames ng ESP32-CAM at ibinibigay sa page ni admin. */
class IotAutomaticScanner
{
    public const FRAME_BYTES = 32768;

    // Laki ng naka-save na preview pagkatapos i-re-encode sa sariling resolution ng camera (hindi pinapaliit).
    public const STORED_FRAME_BYTES = 65536;

    public const PREVIEW_QUALITY = 82;

    // Pinakamaikling pagitan ng uploads; mga bawat 0.8 s nagpapadala ang scanner.
    public const PREVIEW_MIN_SPACING_MS = 500;

    private function device(Request $request): IotDevice
    {
        $device = IotDevice::lockForUpdate()->find($request->attributes->get('iot_device_id'));
        abort_unless($device && ! $device->revoked_at && $device->credential_version === (int) $request->header('X-SB-Key-Version'), 401);

        return $device;
    }

    private function fresh(int $captured): void
    {
        $age = (int) now()->getTimestampMs() - $captured;
        abort_unless($age >= 0 && $age < 5000, 422);
    }

    private function state(IotDevice $device, string $boot): IotDeviceState
    {
        $state = IotDeviceState::find($device->id);
        if (! $state) {
            $state = new IotDeviceState;
            $state->forceFill(['device_id' => $device->id, 'boot_id' => $boot, 'last_seen_at' => now('UTC')->startOfSecond()])->save();
        }

        return $state;
    }

    /** Heartbeat ng device: sine-save ang status at ibinabalik ang dapat gawin ng scanner. */
    public function status(Request $request, array $body): array
    {
        return DB::transaction(function () use ($request, $body) {
            $device = $this->device($request);
            $this->fresh($body['captured_at_ms']);
            $state = $this->state($device, $body['boot_id']);
            // Hindi puwedeng ibalik sa luma ang boot dahil lang sa delayed na heartbeat.
            abort_if($body['captured_at_ms'] < $state->last_status_capture, 409);
            $previousBoot = $state->boot_id;
            app(IotTelemetry::class)->heartbeat($state, $body);
            if ($state->boot_id !== $body['boot_id']) {
                $this->deleteFrame($device->id);
                $state->forceFill(['boot_id' => $body['boot_id'], 'last_session' => 0, 'last_sequence' => 0,
                    'last_capture' => 0, 'frame_at' => null, 'frame_sequence' => 0, 'frame_lease' => null, 'frame_captured_ms' => null]);
            }
            $state->forceFill(['last_seen_at' => now('UTC'), 'camera_state' => $body['camera_state'],
                'last_status_capture' => $body['captured_at_ms'], 'heartbeat_at' => now('UTC')])->save();
            // Gustong ON/OFF at bukas na restart; tinutugma sa sinasabi ng heartbeat na ito.
            $control = app(IotDeviceControl::class)->heartbeat($device, $previousBoot, $body['boot_id'],
                is_array($body['telemetry'] ?? null) ? $body['telemetry'] : []);
            $lease = IotScannerPairing::find($device->id);
            $adminLive = $lease && $lease->automatic && app(IotScannerSessions::class)->live($lease, $device);
            // Hindi kumukuha ng preview images ang naka-disable na scanner.
            $preview = $adminLive && $control['enabled'] && $lease->preview_until?->isFuture();
            if (! $control['enabled']) {
                $this->deleteFrame($device->id);
            }

            return ['ok' => true, 'preview' => (bool) $preview, 'lease_id' => $preview ? $lease->id : null,
                'preview_expires_at' => $preview ? $lease->preview_until->toIso8601String() : null,
                // Hindi pinapansin ng lumang firmware ang keys na ito; ang bago ay hinahawakan o nililinis ang LED/OLED
                // result at ina-apply ang ON/OFF at restart.
                'result' => app(IotVerificationEvents::class)->forDevice($device->id, (bool) $adminLive),
                'control' => $control];
        }, 3);
    }

    /** Tumatanggap ng na-scan na QR galing sa device at vine-verify ito. */
    public function scan(Request $request, array $body): array
    {
        return DB::transaction(function () use ($request, $body) {
            $device = $this->device($request);
            $this->fresh($body['captured_at_ms']);
            $state = $this->state($device, $body['boot_id']);
            abort_unless($state->boot_id === $body['boot_id'], 409);
            // Walang vine-verify ang scanner na pinatay ni admin, kahit hindi pa nito na-apply ang command.
            abort_unless(app(IotDeviceControl::class)->desired($device->id)['enabled'], 409);
            abort_if($body['scanner_session'] < $state->last_session
                || ($body['scanner_session'] === (int) $state->last_session && $body['sequence'] <= $state->last_sequence)
                || $body['captured_at_ms'] < $state->last_capture, 409);
            abort_if(IotDeviceScanEvent::where('device_id', $device->id)->where('boot_id', $body['boot_id'])
                ->where('scanner_session', $body['scanner_session'])->where('sequence', $body['sequence'])->exists(), 409);
            $hash = hash('sha256', $body['payload']);
            abort_if($state->last_payload_hash === $hash && $state->last_scan_at?->gt(now()->subSeconds(3)), 409);
            $result = app(QrTicketVerifier::class)->verify($body['payload']);
            $this->fresh($body['captured_at_ms']);
            $event = new IotDeviceScanEvent;
            $event->forceFill(['id' => (string) Str::uuid(), 'device_id' => $device->id, 'boot_id' => $body['boot_id'],
                'scanner_session' => $body['scanner_session'], 'sequence' => $body['sequence'],
                'captured_at_ms' => $body['captured_at_ms'], 'payload' => $body['payload'],
                'expires_at' => Carbon::createFromTimestampMsUTC($body['captured_at_ms'])->addSeconds(5)])->save();
            app(IotTelemetry::class)->scan($state, $result['valid']);
            app(IotVerificationEvents::class)->opened($device->id, $event->id, $result['valid'], $result['outcome']);
            $state->forceFill(['last_seen_at' => now('UTC'), 'last_session' => $body['scanner_session'],
                'last_sequence' => $body['sequence'], 'last_capture' => $body['captured_at_ms'],
                'last_payload_hash' => $hash, 'last_scan_at' => now('UTC'), 'last_result' => $result['valid'] ? 'valid' : 'invalid'])->save();

            return ['ok' => true, 'event_id' => $event->id, 'valid' => $result['valid'], 'outcome' => $result['outcome']];
        }, 3);
    }

    /** Kinokonekta ang page ni admin sa scanner. */
    public function connect(Request $request, string $id, bool $preview = false): array
    {
        return DB::transaction(function () use ($request, $id, $preview) {
            // Ginagamit ulit ang existing na lease ni admin na naka-bind sa password at session.
            app(IotScannerSessions::class)->challenge($request, $id);
            IotScannerPairing::findOrFail($id)->forceFill(['automatic' => true, 'paired_at' => now('UTC'),
                'challenge_hash' => null, 'preview_until' => $preview ? now('UTC')->addSeconds(10) : null, 'monitor_started_ms' => now()->getTimestampMs()])->save();

            return ['state' => 'connected', 'preview' => $preview];
        }, 3);
    }

    private function browserLease(Request $request): array
    {
        $sessions = app(IotScannerSessions::class);
        $sessions->browserReady();
        $candidate = IotScannerPairing::where('session_hash', hash('sha256', $request->session()->getId()))->first();
        $device = $candidate ? IotDevice::lockForUpdate()->find($candidate->device_id) : null;
        app(AccountEligibility::class)->lock($request->user(), UserRole::Admin);
        $lease = $candidate ? IotScannerPairing::lockForUpdate()->find($candidate->device_id) : null;
        abort_unless($device && $lease && $lease->automatic && $sessions->owns($lease, $request) && $sessions->live($lease, $device), 409);

        return [$device, $lease];
    }

    /** Ibinibigay sa page ang bagong result. */
    public function poll(Request $request): array
    {
        return DB::transaction(function () use ($request) {
            [$device, $lease] = $this->browserLease($request);
            $lease->last_browser_seen_at = now('UTC');
            if ($lease->preview_until?->isFuture()) {
                $lease->preview_until = now('UTC')->addSeconds(10)->min($lease->expires_at);
            }
            $lease->save();
            $events = app(IotVerificationEvents::class);
            $session = hash('sha256', $request->session()->getId());
            // Acknowledge muna, tapos renew: sa event na ito at sa session na ito lang.
            if (is_string($request->input('ack'))) {
                $events->acknowledge($device->id, $request->input('ack'), $session);
            }
            if (is_string($request->input('review'))) {
                $events->renew($device->id, $request->input('review'), $session);
            }
            $state = IotDeviceState::find($device->id);
            $result = null;
            // Isang result lang sa isang pagkakataon. Habang nire-review ni admin ang isa, hindi ibinibigay ang susunod
            // na scans; mag-e-expire sila pagkatapos ng limang segundo at walang transaction na mangyayari.
            $event = $events->underReview($events->current($device->id)) ? null
                : IotDeviceScanEvent::where('device_id', $device->id)->whereNull('consumed_at')
                    ->where('captured_at_ms', '>=', $lease->monitor_started_ms)
                    ->where('captured_at_ms', '>', now()->getTimestampMs() - 5000)
                    ->where('captured_at_ms', '<=', now()->getTimestampMs())
                    ->orderBy('captured_at_ms')->orderBy('id')->lockForUpdate()->first();
            if ($event && IotDeviceScanEvent::whereKey($event->id)->whereNull('consumed_at')->update(['consumed_at' => now('UTC'), 'payload' => null]) === 1) {
                $request->session()->forget(CheckInReservations::SESSION_KEY);
                $evidence = null;
                $result = app(QrTicketVerifier::class)->verify($event->payload, function (QrTicket $ticket) use ($request, &$evidence) {
                    $evidence = app(CheckInReservations::class)->evidence($ticket, $request->user());
                });
                if (now()->getTimestampMs() - $event->captured_at_ms >= 5000) {
                    $result = null;
                } else {
                    if ($evidence) {
                        $state?->forceFill(['last_handoff_age_ms' => now()->getTimestampMs() - $event->captured_at_ms])->save();
                        $request->session()->put(CheckInReservations::SESSION_KEY, $evidence);
                    }
                    $result['event_id'] = $event->id;
                    $events->reviewing($device->id, $event->id, $session, $result);
                }
            }

            return ['state' => 'connected', 'device' => $device->name, 'expires_at' => $lease->expires_at->toIso8601String(),
                'online' => (bool) $state?->heartbeat_at?->gt(now()->subSeconds(15)),
                'last_seen_at' => $state?->last_seen_at->toIso8601String(), 'camera_state' => $state?->camera_state,
                'last_scan_at' => $state?->last_scan_at?->toIso8601String(), 'last_result' => $state?->last_result,
                'active' => $events->activeFor($device->id, $session),
                'preview' => (bool) $lease->preview_until?->isFuture(), 'result' => $result];
        }, 3);
    }

    /** Ino-on o ino-off ang camera preview. */
    public function preview(Request $request, bool $enabled): array
    {
        return DB::transaction(function () use ($request, $enabled) {
            [$device, $lease] = $this->browserLease($request);
            $lease->forceFill(['preview_until' => $enabled ? now('UTC')->addSeconds(10)->min($lease->expires_at) : null])->save();
            if (! $enabled) {
                $this->deleteFrame($device->id);
            }

            return ['preview' => $enabled];
        }, 3);
    }

    /** Tumatanggap ng preview frame galing sa device. */
    public function upload(Request $request, array $body): array
    {
        $jpeg = base64_decode($body['image'], true);
        abort_unless(is_string($jpeg) && strlen($jpeg) <= self::FRAME_BYTES, 422);
        $size = @getimagesizefromstring($jpeg);
        abort_unless($size && $size[2] === IMAGETYPE_JPEG && $size[0] <= 640 && $size[1] <= 480, 422);
        // Nire-re-encode ang pixels para matanggal ang metadata at ibang hindi image na laman. Sariling resolution ng
        // camera ang gamit (hanggang 640x480); dati pinapaliit sa 320 px at pinalalaki sa browser kaya malabo ang
        // preview.
        abort_unless(function_exists('imagecreatefromstring'), 503);
        $image = @imagecreatefromstring($jpeg);
        abort_unless($image, 422);
        ob_start();
        imagejpeg($image, null, self::PREVIEW_QUALITY);
        $clean = ob_get_clean();
        imagedestroy($image);
        abort_unless(is_string($clean) && strlen($clean) <= self::STORED_FRAME_BYTES, 422);

        return DB::transaction(function () use ($request, $body, $clean) {
            $device = $this->device($request);
            $this->fresh($body['captured_at_ms']);
            $lease = IotScannerPairing::find($device->id);
            if ($lease) {
                User::lockForUpdate()->find($lease->admin_id);
                $lease = IotScannerPairing::lockForUpdate()->find($device->id);
            }
            abort_unless($lease && $lease->automatic && $lease->id === $body['lease_id'] && $lease->preview_until?->isFuture()
                && app(IotScannerSessions::class)->live($lease, $device) && app(IotDeviceControl::class)->desired($device->id)['enabled'], 409);
            $state = IotDeviceState::find($device->id);
            abort_unless($state && $state->boot_id === $body['boot_id'], 409);
            if ($state->frame_lease === $lease->id) {
                abort_if($body['sequence'] <= $state->frame_sequence
                    || ($state->frame_at && now()->getTimestampMs() - $state->frame_at->getTimestampMs() < self::PREVIEW_MIN_SPACING_MS), 409);
            }
            abort_unless(Storage::disk('local')->put($this->framePath($device->id), Crypt::encryptString(base64_encode($clean))), 503);
            $state->forceFill(['frame_at' => now('UTC'), 'frame_captured_ms' => $body['captured_at_ms'], 'frame_sequence' => $body['sequence'], 'frame_lease' => $lease->id,
                'last_seen_at' => now('UTC')])->save();

            return ['ok' => true];
        }, 3);
    }

    /** Pinakabagong preview frame. */
    public function frame(Request $request): string
    {
        return $this->frameSnapshot($request)['jpeg'];
    }

    /** Frame at sequence number, o 204 kapag walang bago. */
    public function frameSnapshot(Request $request, ?int $known = null): array
    {
        return DB::transaction(function () use ($request, $known) {
            [$device, $lease] = $this->browserLease($request);
            $state = IotDeviceState::find($device->id);
            abort_unless($lease->preview_until?->isFuture() && app(IotDeviceControl::class)->desired($device->id)['enabled']
                && $state?->frame_lease === $lease->id
                && $state->frame_at?->gt(now()->subSeconds(5)) && Storage::disk('local')->exists($this->framePath($device->id)), 404);
            $age = now()->getTimestampMs() - ($state->frame_captured_ms ?? 0);
            abort_unless($age >= 0 && $age < 5000, 404);

            $sequence = (int) $state->frame_sequence;
            $ageMs = max($age, now()->getTimestampMs() - $state->frame_at->getTimestampMs());
            // Nakikita na ng browser ang frame na ito: kinukumpirma lang na bago pa ito nang hindi pinapadala ulit.
            if ($known !== null && $known === $sequence) {
                return ['jpeg' => null, 'age_ms' => $ageMs, 'sequence' => $sequence];
            }

            return ['jpeg' => base64_decode(Crypt::decryptString(Storage::disk('local')->get($this->framePath($device->id))), true),
                'age_ms' => $ageMs, 'sequence' => $sequence];
        });
    }

    private function framePath(string $id): string
    {
        $root = strtolower(str_replace('\\', '/', Storage::disk('local')->path('')));
        $public = strtolower(rtrim(str_replace('\\', '/', public_path()), '/').'/');
        abort_if(str_starts_with(rtrim($root, '/').'/', $public), 503);

        return 'iot-preview/'.$id.'.frame';
    }

    /** Binubura ang naka-save na frame ng device. */
    public function deleteFrame(string $id): void
    {
        Storage::disk('local')->delete($this->framePath($id));
    }

    /** Nililinis ang lumang leases at frames. */
    public function prune(): void
    {
        IotDeviceScanEvent::where('expires_at', '<=', now('UTC'))->delete();
        IotDeviceState::whereNotNull('frame_at')->where('frame_at', '<=', now('UTC')->subSeconds(5))
            ->eachById(function ($candidate) {
                DB::transaction(function () use ($candidate) {
                    IotDevice::lockForUpdate()->find($candidate->device_id);
                    $state = IotDeviceState::find($candidate->device_id);
                    if ($state?->frame_at?->lte(now('UTC')->subSeconds(5))) {
                        $this->deleteFrame($candidate->device_id);
                    }
                });
            }, 100, 'device_id');
    }
}
