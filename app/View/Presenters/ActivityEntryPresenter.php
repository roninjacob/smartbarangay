<?php

namespace App\View\Presenters;

use App\Enums\ActivityCategory;
use App\Enums\ReservationStatus;
use App\Enums\ResidencyStatus;
use App\Services\ResidencyProfileChanges;
use App\Support\ActivityEvents;
use App\Support\ServiceFee;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;

/**
 * Ginagawang simpleng English ang isang row ng ActivityFeed para sa page at CSV: label, category, Manila time, actor,
 * target (may link kung may admin page), isang linyang summary, luma -> bagong details, at sa sign-in events ang IP
 * address at simpleng "browser on system" na device. Walang query.
 */
class ActivityEntryPresenter
{
    public const REPORTS = ['reservations' => 'Reservation report', 'collections' => 'Collections', 'checkins' => 'Recorded check-ins',
        'documents' => 'Finalized PDFs', 'activity' => 'Activity log'];

    /** Values na pang-identify lang ng revision; walang kahulugan sa nagbabasa. */
    private const HIDDEN_FIELDS = ['revision', 'source_revision', 'source_content_hash', 'residency_revision'];

    /** Ang naging epekto ng palit, hindi ang mismong binago. */
    private const EFFECT_FIELDS = ['residents_notified', 'bookings_cancelled', 'cancelled_requests', 'kept_requests'];

    private const FIELD_LABELS = ['name' => 'Name', 'description' => 'Description', 'fee_amount' => 'Fee', 'is_active' => 'Active',
        'date' => 'Date', 'start_time' => 'Starts', 'end_time' => 'Ends', 'capacity' => 'Capacity', 'service_id' => 'Service number',
        'is_required' => 'Required', 'mime_type' => 'File type', 'file_size' => 'File size (bytes)', 'version' => 'Version',
        'sort_order' => 'Order', 'type' => 'Type', 'start_date' => 'From', 'end_date' => 'To', 'weekdays' => 'Weekdays',
        'reason' => 'Reason', 'weekday' => 'Weekday', 'session' => 'Session', 'booking_closes' => 'Booking for today closes', 'key' => 'Setting', 'value' => 'Value',
        'residency_status' => 'Residency', 'fields' => 'Layout fields', 'identifier' => 'Email typed', 'remembered' => 'Remembered device',
        'report' => 'Report', 'rows' => 'Rows', 'filters' => 'Filters', 'reservation' => 'Request',
        'created' => 'Sessions created', 'updated' => 'Sessions updated', 'deactivated' => 'Sessions turned off', 'skipped' => 'Sessions skipped', 'turned_off' => 'Sessions turned off', 'residents_notified' => 'Residents notified',
        'bookings_cancelled' => 'Bookings cancelled', 'cancelled_requests' => 'Cancelled requests', 'kept_requests' => 'Requests left for the office',
        'removed' => 'Accounts removed', 'kept' => 'Accounts kept', 'sessions_ended' => 'Signed out everywhere',
        'pickup_day' => 'Pickup day', 'pay_first' => 'Pay first before printing', 'note' => 'Note', 'again' => 'Printed before',
        'files' => 'Replaced files', 'amount' => 'Amount',
        'office_hours' => 'Office hours', 'locked_days' => 'Booked days that kept their times', 'old_times' => 'Booked sessions that kept their times'];

    public static function make(object $row): array
    {
        return (new self)->present($row);
    }

    public function present(object $row): array
    {
        $event = (string) $row->event;
        $category = ActivityCategory::tryFrom((string) $row->category) ?? ActivityEvents::category($event);
        $old = $this->json($row->old_values ?? null);
        $new = $this->json($row->new_values ?? null);
        $time = $this->time($row->occurred_at);
        $security = in_array($event, ActivityEvents::SECURITY, true);

        return [
            'key' => $row->source.'-'.$row->source_id,
            'event' => $event,
            'category' => $category,
            'label' => $this->label($event, $old, $new),
            'time' => $time,
            'exact' => $time?->format('M j, Y · g:i A') ?? 'Time not recorded',
            'relative' => $time?->diffForHumans() ?? '',
            'actor' => $this->actor($row, $event),
            'target' => $this->target($row, $event, $old, $new),
            'summary' => $this->summary($row, $event, $old, $new),
            'details' => $this->details($row, $event, $old, $new),
            'note' => filled($row->note ?? null) ? (string) $row->note : null,
            'ip' => $security ? ($row->ip_address ?: 'Not recorded') : null,
            'device' => $security ? self::device($row->user_agent ?? null) : null,
            'resident_id' => ($row->subject_role ?? null) === 'resident' ? (int) $row->subject_user_id : null,
            'resident_name' => ($row->subject_role ?? null) === 'resident' ? (string) $row->subject_name : null,
        ];
    }

    /** "Chrome on Windows" galing sa browser string, o "Unknown device". */
    public static function device(?string $agent): string
    {
        $agent = (string) $agent;
        if ($agent === '') {
            return 'Unknown device';
        }
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') || str_contains($agent, 'Opera') => 'Opera',
            str_contains($agent, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Chrome/') || str_contains($agent, 'CriOS/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'Unknown browser',
        };
        $system = match (true) {
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS X') || str_contains($agent, 'Macintosh') => 'macOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => 'unknown system',
        };

        return $browser.' on '.$system;
    }

    private function label(string $event, array $old, array $new): string
    {
        if ($event === 'updated_resident_account' && array_key_exists('is_active', $new) && ($old['is_active'] ?? null) !== $new['is_active']) {
            return $new['is_active'] ? 'Account reactivated' : 'Account deactivated';
        }

        return ActivityEvents::label($event);
    }

    private function actor(object $row, string $event): array
    {
        if ($row->actor_id === null) {
            $anonymous = in_array($event, [ActivityEvents::LOGIN_FAILED, ActivityEvents::LOGIN_THROTTLED, ActivityEvents::PASSWORD_RESET_REQUESTED], true);

            return ['name' => match (true) {
                $anonymous => 'Unknown visitor',
                in_array($event, ActivityEvents::CONSOLE, true) => 'System (SSH)',
                default => 'System',
            }, 'role' => null];
        }
        if ($row->actor_name === null) {
            return ['name' => 'Former account', 'role' => null];
        }

        return ['name' => (string) $row->actor_name, 'role' => $row->actor_role ? ucfirst((string) $row->actor_role) : null];
    }

    private function target(object $row, string $event, array $old, array $new): ?array
    {
        if ($row->reservation_id !== null) {
            return ['label' => 'Request #'.$row->reservation_id.($row->service_name ? ' · '.$row->service_name : ''),
                'url' => route('admin.reservations.show', (int) $row->reservation_id)];
        }
        if ($row->subject_user_id !== null) {
            return ['label' => (string) $row->subject_name,
                'url' => $row->subject_role === 'resident' ? route('admin.users.show', (int) $row->subject_user_id) : null];
        }
        if ($event === ActivityEvents::CSV_EXPORTED) {
            return ['label' => (self::REPORTS[$new['report'] ?? ''] ?? 'Report').' CSV', 'url' => null];
        }
        if (($kind = ActivityEvents::settingKind($event)) !== null) {
            $values = $new !== [] ? $new : $old;
            $name = $values['name'] ?? $values['key'] ?? null;
            $label = ActivityEvents::SETTING_KINDS[$kind].($name !== null ? ': '.$this->text($name) : '');
            $url = str_starts_with($event, 'deleted_') || $row->target_id === null ? null : match ($kind) {
                'service' => route('admin.services.edit', (int) $row->target_id),
                'schedule' => $this->calendarDay($values['date'] ?? null),
                'sitio' => route('admin.sitios.index'),
                'same_day_booking' => route('admin.schedules.calendar').'#same-day-booking',
                'office_hour', 'schedule_closure', 'schedule_open_day' => route('admin.schedules.calendar'),
                default => null,
            };

            return ['label' => $label, 'url' => $url];
        }
        if ($event === ActivityEvents::OFFICE_HOURS_SYNCED) {
            return ['label' => 'Office hours', 'url' => route('admin.schedules.calendar')];
        }

        return null;
    }

    /** "December 22, 2026" galing sa Y-m-d na value. */
    private function day(mixed $date): string
    {
        return is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? CarbonImmutable::parse($date)->format('F j, Y') : 'another day';
    }

    /** Schedules calendar sa araw ng session, o ang calendar mismo kapag walang magamit na petsa. */
    private function calendarDay(mixed $date): string
    {
        return is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
            ? route('admin.schedules.calendar', ['month' => substr($date, 0, 7), 'date' => $date]).'#day-panel' : route('admin.schedules.calendar');
    }

    private function summary(object $row, string $event, array $old, array $new): string
    {
        $actor = $this->actor($row, $event)['name'];
        $request = 'Request #'.$row->reservation_id;
        $identifier = $this->text($new['identifier'] ?? '') ?: 'an unknown email';

        return match ($event) {
            ActivityEvents::LOGIN_SUCCEEDED => $actor.' signed in'.(($new['remembered'] ?? false) ? ' (remembered device).' : '.'),
            ActivityEvents::LOGOUT => $actor.' signed out.',
            ActivityEvents::SIGNED_OUT_IDLE => $actor.' was signed out after a period without activity.',
            ActivityEvents::ADMIN_PASSWORD_RESET => 'A new password was set for '.($row->subject_name ?? 'an admin').' from the server. They were signed out everywhere.',
            ActivityEvents::ADMIN_ACTIVATED => ($row->subject_name ?? 'An admin').' can sign in again (set from the server).',
            ActivityEvents::ADMIN_DEACTIVATED => ($row->subject_name ?? 'An admin').' was deactivated from the server and signed out everywhere.',
            ActivityEvents::UNVERIFIED_CLEANUP => 'Daily cleanup removed '.number_format((int) ($new['removed'] ?? 0)).' '.((int) ($new['removed'] ?? 0) === 1 ? 'account' : 'accounts').' with an unverified email.',
            ActivityEvents::LOGIN_FAILED => 'Sign-in failed for '.$identifier.(isset($new['reason']) ? ': '.$this->text($new['reason']).'.' : '.'),
            ActivityEvents::LOGIN_THROTTLED => 'Too many sign-in attempts for '.$identifier.'. Sign-in was paused for a short time.',
            ActivityEvents::PASSWORD_RESET_REQUESTED => 'A password reset link was requested for '.$identifier.'.',
            ActivityEvents::PASSWORD_RESET_COMPLETED => $actor.' set a new password with a reset link.',
            ActivityEvents::PASSWORD_CHANGED => $actor.' changed their password'.(($new['other_devices_signed_out'] ?? false) ? ' and was signed out on other devices.' : '.'),
            ActivityEvents::EMAIL_VERIFIED => $actor.' verified their email address.',
            ActivityEvents::CSV_EXPORTED => 'Downloaded the '.(self::REPORTS[$new['report'] ?? ''] ?? 'report').' CSV ('.number_format((int) ($new['rows'] ?? 0)).' '.((int) ($new['rows'] ?? 0) === 1 ? 'row' : 'rows').').',
            ActivityEvents::CERTIFICATE_DOWNLOADED => 'Downloaded the final certificate PDF for '.$request.'.',
            ActivityEvents::CERTIFICATE_PRINTED => (($new['again'] ?? false) ? 'Opened the certificate again for printing: ' : 'Printed the certificate for ').$request.'.',
            ActivityEvents::CERTIFICATE_VOIDED => 'The certificate for '.$request.' is void'.(isset($new['reason']) ? ': '.lcfirst($this->text($new['reason'])).'.' : '.'),
            ActivityEvents::DETAILS_CORRECTED => 'The office corrected '.$this->profileFields($old, $new).' in '.$request.'.',
            ActivityEvents::CERTIFICATE_REPLACED => 'A new copy of the certificate was made for '.$request.', with the same details.',
            ActivityEvents::REQUEST_EDITED => ($row->subject_name ?? 'The resident').' changed '.$request.': '.$this->editedParts($old, $new).'.',
            ActivityEvents::PAYMENT_VOIDED => 'The payment of '.ServiceFee::format($this->text($old['amount'] ?? '') ?: null).' for '.$request.' was recorded by mistake and is void. It is in no total.',
            ActivityEvents::PICKUP_DAY_CHANGED => ($row->actor_role ?? null) === 'admin' ? 'The office set the pickup day of '.$request.' to '.$this->day($new['pickup_day'] ?? null).' (before: '.$this->day($old['pickup_day'] ?? null).').'
                : ($row->subject_name ?? 'The resident').' will pick up '.$request.' on '.$this->day($new['pickup_day'] ?? null).' (changed from '.$this->day($old['pickup_day'] ?? null).').',
            ActivityEvents::PAY_FIRST_CHANGED => 'Pay first before printing was turned '.(($new['pay_first'] ?? false) ? 'on' : 'off').' for '.($row->subject_name ?? 'a resident').'.',
            ActivityEvents::REQUEST_REOPENED => $request.' was reopened. It is '.$this->reservationStatus($row->to_status, 'open').' again.',
            ActivityEvents::CERTIFICATE_GENERATED => 'Generated the final certificate for '.$request.'.',
            ActivityEvents::REQUEST_SUBMITTED => ($row->subject_name ?? 'A resident').' submitted '.($row->service_name ? 'a '.$row->service_name.' request' : 'a request').'.',
            ActivityEvents::STATUS_CHANGED => $request.': '.$this->reservationStatus($row->from_status, 'New').' → '.$this->reservationStatus($row->to_status, 'Unknown').'.',
            ActivityEvents::QR_ISSUED => 'QR ticket issued for '.$request.'.',
            ActivityEvents::CHECKED_IN => 'Resident arrival recorded for '.$request.'. Payment and completion stay separate.',
            ActivityEvents::PAYMENT_RECORDED => 'On-site payment of '.ServiceFee::format($row->amount === null ? null : (string) $row->amount).' recorded for '.$request.'.',
            ActivityEvents::RESIDENCY_REVIEWED => 'Residency of '.($row->subject_name ?? 'a resident').': '.$this->residencyStatus($row->from_status).' → '.$this->residencyStatus($row->to_status).'.',
            ActivityEvents::RESIDENCY_PROFILE_CHANGED => ($row->subject_name ?? 'A resident').' changed '.$this->profileFields($old, $new).'.',
            ActivityEvents::RESIDENCY_RESUBMITTED => ($row->subject_name ?? 'A resident').' submitted their profile for review again (it was '.$this->residencyStatus($old['residency_status'] ?? null).').',
            ActivityEvents::REQUEST_MESSAGE_SENT => $actor.' sent a message about '.$request.'.',
            ActivityEvents::RESIDENCY_MESSAGE_SENT => $actor.' sent a message about the residency of '.($row->subject_name ?? 'a resident').'.',
            ActivityEvents::OFFICE_HOURS_SYNCED => $this->officeHoursChange($old, $new).'Office hours sessions updated: '.(int) ($new['created'] ?? 0).' created, '.(int) ($new['updated'] ?? 0).' changed.'.$this->notified($new),
            'updated_same_day_booking' => 'Booking for today now closes '.lcfirst($this->text($new['booking_closes'] ?? '')).' (before: '.lcfirst($this->text($old['booking_closes'] ?? '')).').',
            default => $this->settingSummary($row, $event, $old, $new),
        };
    }

    /** "Office hours changed from … to …. 2 booked days kept their times. " o wala kapag walang nagbago sa oras. */
    private function officeHoursChange(array $old, array $new): string
    {
        $days = (int) ($new['locked_days'] ?? 0);
        $kept = $days > 0 ? $days.' booked '.($days === 1 ? 'day kept its times. ' : 'days kept their times. ') : '';
        $hours = $new['office_hours'] ?? null;
        if ($hours === null || $hours === ($old['office_hours'] ?? null)) {
            return $kept;
        }

        return (isset($old['office_hours']) ? 'Office hours changed from '.$old['office_hours'].' to '.$hours : 'Office hours set to '.$hours).'. '.$kept;
    }

    private function settingSummary(object $row, string $event, array $old, array $new): string
    {
        $label = $this->label($event, $old, $new);
        $target = $this->target($row, $event, $old, $new)['label'] ?? null;
        $changed = count(array_diff($this->diff($old, $new), self::EFFECT_FIELDS));

        return $label.($target ? ' ('.$target.')' : '').($changed > 0 && str_starts_with($event, 'updated_') ? ': '.$changed.' '.($changed === 1 ? 'value' : 'values').' changed.' : '.').$this->cancelled($new).$this->notified($new);
    }

    /** " Reason: … 3 bookings cancelled. 1 left for the office to handle." kapag may bookings ang isinarang araw. */
    private function cancelled(array $new): string
    {
        $count = (int) ($new['bookings_cancelled'] ?? 0);
        $kept = count((array) ($new['kept_requests'] ?? []));

        return (filled($new['reason'] ?? null) && $count + $kept > 0 ? ' Reason: '.rtrim($this->text($new['reason']), '.').'.' : '')
            .($count > 0 ? ' '.$count.' '.($count === 1 ? 'booking' : 'bookings').' cancelled.' : '')
            .($kept > 0 ? ' '.$kept.' left for the office to handle.' : '');
    }

    /** " 3 residents notified." kapag sinabihan ng schedule change ang mga naka-book. */
    private function notified(array $new): string
    {
        $count = (int) ($new['residents_notified'] ?? 0);

        return $count > 0 ? ' '.$count.' '.($count === 1 ? 'resident' : 'residents').' notified.' : '';
    }

    /** @return list<array{field: string, old: ?string, new: ?string}> */
    private function details(object $row, string $event, array $old, array $new): array
    {
        if (in_array($event, [ActivityEvents::STATUS_CHANGED, ActivityEvents::REQUEST_REOPENED], true)) {
            return [['field' => 'Status', 'old' => $this->reservationStatus($row->from_status, 'New'), 'new' => $this->reservationStatus($row->to_status, 'Unknown')]];
        }
        if ($event === ActivityEvents::RESIDENCY_REVIEWED) {
            return [['field' => 'Residency', 'old' => $this->residencyStatus($row->from_status), 'new' => $this->residencyStatus($row->to_status)]];
        }
        if ($event === ActivityEvents::PAYMENT_RECORDED) {
            return [['field' => 'Amount', 'old' => null, 'new' => ServiceFee::format($row->amount === null ? null : (string) $row->amount)]];
        }
        if (in_array($event, [ActivityEvents::RESIDENCY_PROFILE_CHANGED, ActivityEvents::DETAILS_CORRECTED, ActivityEvents::REQUEST_EDITED], true)) {
            $rows = [];
            foreach ($this->diff($old['fields'] ?? [], $new['fields'] ?? []) as $field) {
                $rows[] = ['field' => ResidencyProfileChanges::LABELS[$field] ?? $this->fieldLabel($field),
                    'old' => $this->value($old['fields'][$field] ?? null), 'new' => $this->value($new['fields'][$field] ?? null)];
            }
            if (($old['residency_status'] ?? null) !== ($new['residency_status'] ?? null)) {
                $rows[] = ['field' => 'Residency', 'old' => $this->residencyStatus($old['residency_status'] ?? null), 'new' => $this->residencyStatus($new['residency_status'] ?? null)];
            }
            foreach (array_intersect(['files', 'reason'], array_keys($new)) as $extra) {
                $rows[] = ['field' => $this->fieldLabel($extra), 'old' => null, 'new' => $this->value($new[$extra])];
            }

            return $rows;
        }
        if ($event === ActivityEvents::CSV_EXPORTED) {
            $filters = collect($new['filters'] ?? [])->map(fn ($value, $key) => $this->fieldLabel((string) $key).': '.$this->value($value))->implode(', ');

            return [['field' => 'Report', 'old' => null, 'new' => self::REPORTS[$new['report'] ?? ''] ?? 'Report'],
                ['field' => 'Filters', 'old' => null, 'new' => $filters !== '' ? $filters : 'None'],
                ['field' => 'Rows', 'old' => null, 'new' => number_format((int) ($new['rows'] ?? 0))]];
        }

        return array_map(fn (string $field) => ['field' => $this->fieldLabel($field), 'old' => array_key_exists($field, $old) ? $this->value($old[$field]) : null,
            'new' => array_key_exists($field, $new) ? $this->value($new[$field]) : null], $this->diff($old, $new));
    }

    /** Keys na iba ang value (dinagdag, tinanggal o binago), tanggal ang technical revision keys. */
    private function diff(array $old, array $new): array
    {
        $keys = array_values(array_unique([...array_keys($old), ...array_keys($new)]));

        return array_values(array_filter($keys, fn ($key) => ! in_array($key, self::HIDDEN_FIELDS, true)
            && (! array_key_exists($key, $old) || ! array_key_exists($key, $new) || $old[$key] !== $new[$key])));
    }

    private function profileFields(array $old, array $new): string
    {
        $fields = array_map(fn ($field) => ResidencyProfileChanges::LABELS[$field] ?? $this->fieldLabel($field), $this->diff($old['fields'] ?? [], $new['fields'] ?? []));

        return $fields === [] ? 'no profile values' : implode(', ', $fields);
    }

    private function editedParts(array $old, array $new): string
    {
        return implode(', ', [...$this->diff($old['fields'] ?? [], $new['fields'] ?? []), ...array_map(fn ($file) => $this->text($file).' (new file)', (array) ($new['files'] ?? []))]);
    }

    private function fieldLabel(string $field): string
    {
        return self::FIELD_LABELS[$field] ?? ucfirst(str_replace('_', ' ', $field));
    }

    private function value(mixed $value): string
    {
        return match (true) {
            $value === null || $value === '' => '(empty)',
            is_bool($value) => $value ? 'Yes' : 'No',
            is_array($value) && array_is_list($value) && count(array_filter($value, 'is_scalar')) === count($value) => $this->text(implode(', ', $value)) ?: '(none)',
            is_array($value) => count($value).' '.(count($value) === 1 ? 'item' : 'items'),
            default => $this->text((string) $value),
        };
    }

    private function text(mixed $value): string
    {
        return mb_strimwidth(trim((string) $value), 0, 200, '…');
    }

    private function reservationStatus(?string $status, string $fallback): string
    {
        if ($status === 'closed_without_release') {
            return 'Closed without release';
        }

        return $status === null ? $fallback : (ReservationStatus::tryFrom($status)?->label() ?? $fallback);
    }

    private function residencyStatus(?string $status): string
    {
        return $status === null ? 'Not set' : (ResidencyStatus::tryFrom($status)?->label() ?? ucfirst(str_replace('_', ' ', $status)));
    }

    private function json(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        $decoded = is_string($value) ? json_decode($value, true) : null;

        return is_array($decoded) ? $decoded : [];
    }

    private function time(mixed $value): ?CarbonImmutable
    {
        try {
            return $value === null ? null : CarbonImmutable::parse($value, 'UTC')->setTimezone('Asia/Manila');
        } catch (InvalidFormatException) {
            return null;
        }
    }
}
