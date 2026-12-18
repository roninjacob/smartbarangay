<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\BarangaySetting;
use App\Models\DocumentTemplate;
use App\Models\OfficeHour;
use App\Models\Schedule;
use App\Models\ScheduleClosure;
use App\Models\ScheduleOpenDay;
use App\Models\Service;
use App\Models\ServiceDocumentTemplate;
use App\Models\ServiceRequirement;
use App\Models\Sitio;
use App\Models\User;
use App\Support\SameDayBooking;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/** Nire-record sa Activity log ang bawat palit ng settings (services, sitios, officials at iba pa). */
class ConfigurationAudit
{
    /** Hash ng kasalukuyang values, para malaman kung may ibang nakapagbago. */
    public function revision(Model $target): string
    {
        $state = [$target::class, $target->getKey(), $this->values($target), $target->getRawOriginal('updated_at')];
        if ($target instanceof Service) {
            $state[] = $target->documentTemplate()->first()?->revision();
        }

        return hash_hmac('sha256', json_encode($state, JSON_THROW_ON_ERROR), config('app.key'));
    }

    /** Tinatanggihan ang save kapag may ibang nakapagbago na habang bukas ang form. */
    public function requireRevision(Model $target, mixed $revision): void
    {
        if (! is_string($revision) || ! hash_equals($this->revision($target), $revision)) {
            throw ValidationException::withMessages(['edit_revision' => 'These details have changed or this form is out of date. Reload the edit page and review the latest values before saving.']);
        }
    }

    /** Values ng record na isasama sa audit. */
    public function values(Model $target): array
    {
        $fields = match ($target::class) {
            Service::class => ['name', 'description', 'fee_amount', 'is_active'],
            Schedule::class => ['date', 'start_time', 'end_time', 'capacity', 'is_active'],
            ServiceRequirement::class => ['service_id', 'name', 'description', 'is_required'],
            User::class => ['is_active'],
            ServiceDocumentTemplate::class => ['service_id', 'mime_type', 'file_size'],
            DocumentTemplate::class => ['service_id', 'version', 'is_active', 'source_revision', 'source_content_hash'],
            Sitio::class => ['name', 'sort_order', 'is_active'],
            ScheduleClosure::class => ['type', 'start_date', 'end_date', 'weekdays', 'reason'],
            ScheduleOpenDay::class => ['date', 'reason'],
            OfficeHour::class => ['weekday', 'session', 'start_time', 'end_time', 'capacity'],
            BarangaySetting::class => ['key', 'value'],
            default => throw new LogicException('Unsupported audit target.'),
        };
        if ($target instanceof BarangaySetting && $target->key === BarangaySetting::SAME_DAY_BOOKING) {
            return ['booking_closes' => SameDayBooking::fromStored($target->value)->description()];
        }
        $values = $target->only($fields);
        if ($target instanceof Schedule || $target instanceof ScheduleOpenDay) {
            $values['date'] = $target->date->toDateString();
        }
        if ($target instanceof ScheduleClosure) {
            $values['start_date'] = $target->start_date->toDateString();
            $values['end_date'] = $target->end_date?->toDateString();
        }

        if ($target instanceof ServiceDocumentTemplate) {
            $values['revision'] = $target->revision();
        }
        if ($target instanceof DocumentTemplate) {
            $values['fields'] = $target->fields()->orderBy('id')->with('positions')->get()->map(fn ($field) => [
                ...$field->only(['field_name', 'label', 'source', 'field_type', 'is_required', 'sort_order', 'options', 'validation_rules']),
                'positions' => $field->positions->sortBy('id')->values()->map(fn ($position) => $position->only([
                    'page_number', 'x_position', 'y_position', 'width', 'height', 'font_size', 'alignment', 'text_behavior',
                ]))->all(),
            ])->all();
        }

        return $values;
    }

    /** Nagsusulat ng audit entry na may luma at bagong values. */
    public function record(User $actor, Model $target, string $operation, array $old, array $new): void
    {
        if (DB::transactionLevel() === 0 || ! in_array($operation, ['created', 'updated', 'deleted'], true)) {
            throw new LogicException('Configuration audit must share the configuration transaction.');
        }
        $kind = match ($target::class) {
            Service::class => 'service', Schedule::class => 'schedule', ServiceRequirement::class => 'requirement',
            User::class => 'resident_account', DocumentTemplate::class => 'document_configuration',
            ServiceDocumentTemplate::class => 'official_template', Sitio::class => 'sitio',
            ScheduleClosure::class => 'schedule_closure', ScheduleOpenDay::class => 'schedule_open_day',
            OfficeHour::class => 'office_hour',
            BarangaySetting::class => $target->key === BarangaySetting::SAME_DAY_BOOKING ? 'same_day_booking' : 'barangay_setting',
            default => throw new LogicException('Unsupported audit target.'),
        };
        $admin = User::findOrFail($actor->id);
        abort_unless($admin->role === UserRole::Admin && $admin->is_active && $admin->hasVerifiedEmail(), 403);
        if ($operation === 'updated' && $old === $new) {
            return;
        }
        app(ActivityRecorder::class)->record($operation.'_'.$kind, $admin->id, $target->getKey(), $old, $new);
    }
}
