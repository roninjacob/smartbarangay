<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\BarangaySetting;
use App\Models\DocumentField;
use App\Models\Reservation;
use App\Models\Schedule;
use App\Models\Service;
use App\Models\User;
use App\Services\CanonicalDocumentPreview;
use App\Services\GeneratedReservationDocuments;
use App\Services\ReservationDocumentInformation;
use App\Services\ReservationDocumentPreview;
use App\Support\CertificateTypography;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;
use Tests\Support\CertificatePdf;
use Tests\Support\RecordsCheckIn;
use Tests\TestCase;

/** Prompt 06C-2: the officials' names in Settings and the three office fields on certificates. */
class BarangayOfficialsTest extends TestCase
{
    use RecordsCheckIn;

    private const OFFICE = ['resident_name', 'punong_barangay_name', 'barangay_secretary_name', 'prepared_by_name'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'cache.default' => 'array', 'session.driver' => 'array']);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]);
        Storage::fake('local');
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-11-12 09:00:00', 'Asia/Manila'));
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    private function admin(string $name = 'Admin Prepares'): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'is_active' => true, 'name' => $name]);
    }

    private function resident(): User
    {
        $user = User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true,
            'name' => 'Ana Dela Cruz', 'first_name' => 'Ana', 'last_name' => 'Dela Cruz', 'contact_number' => '09171234567',
            'address' => '12, Coastal Road, Purok 1, Barangay Calayo, Nasugbu, Batangas']);
        $user->profile()->make()->forceFill(['birthdate' => '2000-01-01', 'address_street' => 'Coastal Road'])->save();

        return $user;
    }

    private function officials(string $captain = 'Señor Ñoño Ibáñez', string $secretary = 'María Lourdes Peña'): void
    {
        foreach ([BarangaySetting::PUNONG_BARANGAY => $captain, BarangaySetting::SECRETARY => $secretary] as $key => $value) {
            (new BarangaySetting)->forceFill(['key' => $key, 'value' => $value])->save();
        }
    }

    /** @return array{User, User, Service, Reservation} */
    private function fixture(array $names = self::OFFICE, bool $required = false): array
    {
        $admin = $this->admin();
        $resident = $this->resident();
        $service = Service::create(['name' => 'Barangay Clearance', 'fee_amount' => '0.00']);
        $bytes = CertificatePdf::bytes();
        $path = 'service-document-templates/'.$service->id.'/'.str_repeat('b', 40).'.pdf';
        Storage::disk('local')->put($path, $bytes);
        $master = $service->documentTemplate()->create(['original_filename' => 'Official.pdf', 'stored_path' => $path,
            'mime_type' => 'application/pdf', 'file_size' => strlen($bytes), 'uploaded_at' => now()]);
        $template = $service->dynamicDocumentTemplate()->make();
        $template->forceFill(['service_document_template_id' => $master->id, 'source_revision' => $master->revision(),
            'source_content_hash' => hash('sha256', $bytes), 'source_filename' => 'Official.pdf', 'version' => 1, 'is_active' => true])->save();
        foreach ($names as $index => $name) {
            $field = $template->fields()->create(['field_name' => $name, 'source' => 'system', 'label' => DocumentField::SYSTEM_LABELS[$name],
                'field_type' => DocumentField::SYSTEM_FIELDS[$name], 'is_required' => $required, 'sort_order' => $index]);
            $field->positions()->create(['page_number' => 1, 'x_position' => 40, 'y_position' => 60 + $index * 40, 'width' => 400,
                'height' => 24, 'font_size' => 12, 'alignment' => 'left', 'text_behavior' => 'auto_resize']);
        }
        $schedule = Schedule::create(['date' => now('Asia/Manila')->addDays(2)->toDateString(), 'start_time' => '09:00', 'end_time' => '10:00', 'capacity' => 10]);
        $reservation = $resident->reservations()->create(['service_id' => $service->id, 'schedule_id' => $schedule->id, 'status' => 'approved']);
        $information = app(ReservationDocumentInformation::class);
        $template->load('fields');
        $profile = $information->profile($resident);
        // The resident never supplies office fields, even when they are marked required.
        $this->assertSame([], $information->missingRequiredProfileFields($template, $profile));
        $information->validate($template, [], $profile);
        $information->store($reservation, $template, [], $profile);

        return [$resident, $admin, $service, $this->recordCheckIn($reservation, $admin->id)];
    }

    public function test_migration_creates_and_drops_the_settings_table(): void
    {
        $this->assertTrue(Schema::hasTable('barangay_settings'));
        $this->assertTrue(Schema::hasColumns('barangay_settings', ['id', 'key', 'value', 'created_at', 'updated_at']));
        // Seven steps: the 06G audit log migration, the three 08D migrations, the 08D-4A one and the 08D-4B one run after this one.
        Artisan::call('migrate:rollback', ['--database' => 'sqlite', '--step' => 7, '--force' => true]);
        $this->assertFalse(Schema::hasTable('barangay_settings'));
        Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]);
        $this->assertTrue(Schema::hasTable('barangay_settings'));
    }

    public function test_admin_saves_trimmed_officials_with_validation_and_audit(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.settings.edit'))->assertOk()
            ->assertSee('Barangay officials')->assertSee('Punong Barangay full name')->assertSee('Barangay Secretary full name')
            ->assertSee('action="'.route('admin.settings.officials.update').'"', false);

        $this->from(route('admin.settings.edit'))->put(route('admin.settings.officials.update'), ['punong_barangay_name' => ' ', 'barangay_secretary_name' => str_repeat('a', 121)])
            ->assertRedirect(route('admin.settings.edit').'#barangay-officials')->assertSessionHasErrorsIn('officials', ['punong_barangay_name', 'barangay_secretary_name']);
        $this->assertDatabaseCount('barangay_settings', 0);

        $this->put(route('admin.settings.officials.update'), ['punong_barangay_name' => '  Juan Dela Cruz  ', 'barangay_secretary_name' => 'Maria Santos'])
            ->assertRedirect(route('admin.settings.edit').'#barangay-officials')->assertSessionHas('status', 'The barangay officials have been saved.');
        $this->assertSame([BarangaySetting::PUNONG_BARANGAY => 'Juan Dela Cruz', BarangaySetting::SECRETARY => 'Maria Santos'], BarangaySetting::officialNames());
        $this->assertSame(2, AuditLog::where('action', 'created_barangay_setting')->count());

        $this->put(route('admin.settings.officials.update'), ['punong_barangay_name' => 'Juan Dela Cruz', 'barangay_secretary_name' => 'Maria S. Reyes'])->assertSessionHasNoErrors();
        $log = AuditLog::where('action', 'updated_barangay_setting')->sole();
        $this->assertSame(['key' => BarangaySetting::SECRETARY, 'value' => 'Maria Santos'], $log->old_values);
        $this->assertSame(['key' => BarangaySetting::SECRETARY, 'value' => 'Maria S. Reyes'], $log->new_values);
        $this->assertDatabaseCount('barangay_settings', 2);
        $this->get(route('admin.settings.edit'))->assertSee('value="Maria S. Reyes"', false);
    }

    public function test_officials_are_admin_only(): void
    {
        $resident = $this->resident();
        $this->put(route('admin.settings.officials.update'), ['punong_barangay_name' => 'X', 'barangay_secretary_name' => 'Y'])->assertRedirect(route('login'));
        $this->actingAs($resident)->put(route('admin.settings.officials.update'), ['punong_barangay_name' => 'X', 'barangay_secretary_name' => 'Y'])->assertForbidden();
        $this->get(route('resident.settings.edit'))->assertOk()->assertDontSee('Barangay officials');
        $this->assertDatabaseCount('barangay_settings', 0);
    }

    public function test_designer_lists_the_three_office_fields_with_samples(): void
    {
        [, $admin, $service] = $this->fixture(['resident_name']);
        $fields = collect($this->actingAs($admin)->get(route('admin.services.document-layout.edit', $service))->assertOk()
            ->assertSee('Barangay officials')->viewData('designer')['fields']);
        foreach (['punong_barangay_name' => 'Punong Barangay name', 'barangay_secretary_name' => 'Barangay Secretary name', 'prepared_by_name' => 'Prepared by'] as $name => $label) {
            $field = $fields->firstWhere('name', $name);
            $this->assertSame($label, $field['label']);
            $this->assertSame('text', $field['type']);
            $this->assertNotSame('', $field['sample']);
        }
        $this->get(route('admin.services.document-fields.create', $service))->assertOk()->assertSee('value="prepared_by_name"', false);
    }

    public function test_finalize_is_blocked_until_the_used_officials_are_set_then_prints_them_in_the_pdf(): void
    {
        [, $admin, $service, $reservation] = $this->fixture(required: true);
        $generated = app(GeneratedReservationDocuments::class);
        $block = $generated->finalizeBlock($reservation->fresh());
        $this->assertSame('Set the barangay officials in Settings first: Punong Barangay and Barangay Secretary name.', $block);
        $this->actingAs($admin)->get(route('admin.reservations.show', $reservation))->assertOk()
            ->assertSee('Set the barangay officials in Settings first')->assertSee(route('admin.settings.edit').'#barangay-officials', false);
        $this->get(route('admin.services.certificates.index', $service))->assertOk()->assertSee('data-officials-warning', false)
            ->assertSee('This certificate prints the Punong Barangay and Barangay Secretary name, which is not set yet.');

        $this->officials();
        $this->assertNull($generated->finalizeBlock($reservation->fresh()));
        $this->get(route('admin.services.certificates.index', $service))->assertOk()->assertDontSee('data-officials-warning', false);

        $preview = app(CanonicalDocumentPreview::class);
        $artifact = $preview->create($reservation->fresh(), $admin);
        $bytes = $preview->reviewed($reservation->fresh(), $admin, $artifact['token']);
        $texts = array_column(app(ReservationDocumentPreview::class)->data($reservation->fresh(), null, $admin)['placements'], 'text');
        $this->assertSame(['Ana Dela Cruz', 'Señor Ñoño Ibáñez', 'María Lourdes Peña', 'Admin Prepares'], $texts);
        $document = $generated->generate($reservation->fresh(), $admin, $artifact['token']);
        $this->assertSame($bytes, $generated->bytes($reservation->fresh()));

        $text = (new Parser)->parseContent($bytes)->getText();
        foreach (['Señor Ñoño Ibáñez', 'María Lourdes Peña', 'Admin Prepares'] as $name) {
            $this->assertStringContainsString($name, $text);
        }

        // A finalized certificate keeps its file: later name changes never block or alter it.
        BarangaySetting::query()->update(['value' => null]);
        $this->assertNull($generated->officialsBlock($reservation->fresh()));
        $this->assertNull($generated->printBlock($reservation->fresh()));
        $this->assertSame($document->content_hash, hash('sha256', $generated->bytes($reservation->fresh())));
    }

    public function test_a_residents_preview_leaves_prepared_by_blank(): void
    {
        [$resident, , , $reservation] = $this->fixture();
        $this->officials('Juan Dela Cruz', 'Maria Santos');
        $texts = array_column(app(ReservationDocumentPreview::class)->data($reservation->fresh(), null, $resident)['placements'], 'text');
        $this->assertSame(['Ana Dela Cruz', 'Juan Dela Cruz', 'Maria Santos', ''], $texts);
    }

    public function test_requests_without_office_fields_are_never_blocked(): void
    {
        [, , , $reservation] = $this->fixture(['resident_name']);
        $this->assertNull(app(GeneratedReservationDocuments::class)->finalizeBlock($reservation->fresh()));
    }

    public function test_dejavu_serif_stays_the_default_certificate_font(): void
    {
        // Liberation Serif could not be obtained offline in 06C-2, so the documented fallback applies.
        $this->assertSame('serif', CertificateTypography::key());
        $this->assertStringContainsString('DejaVuSerifCondensed.ttf', CertificateTypography::pdfFontPath());
    }
}
