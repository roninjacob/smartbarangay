<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\ResidentProfile;
use App\Models\Service;
use App\Models\Sitio;
use App\Models\User;
use App\Services\ConfigurationAudit;
use App\Support\CertificateTypography;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CertificatePdf;
use Tests\TestCase;

/** Services list readiness, the guided "Service setup", Sitios dialogs and the navigation change. */
class ServiceSetupTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'database.connections.sqlite.foreign_key_constraints' => true,
            'session.driver' => 'array', 'cache.default' => 'array', 'mail.default' => 'array']);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]);
        Storage::fake('local');
        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00:00', 'Asia/Manila'));
        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    /** A service with a fee, one requirement, an uploaded PDF and active automatic filling with one placed field. */
    private function readyService(string $name = 'Barangay Clearance'): Service
    {
        $service = Service::create(['name' => $name, 'fee_amount' => '50.00', 'is_active' => true]);
        $service->serviceRequirements()->create(['name' => 'Valid ID', 'is_required' => true]);
        $path = 'service-document-templates/'.$service->id.'/'.str_repeat('a', 40).'.pdf';
        $bytes = CertificatePdf::twoPages();
        Storage::disk('local')->put($path, $bytes);
        $pdf = $service->documentTemplate()->create(['original_filename' => 'Official.pdf', 'stored_path' => $path,
            'mime_type' => 'application/pdf', 'file_size' => strlen($bytes), 'uploaded_at' => now()]);
        $template = $service->dynamicDocumentTemplate()->make();
        $template->forceFill(['service_document_template_id' => $pdf->id, 'source_revision' => $pdf->revision(),
            'source_content_hash' => hash('sha256', $bytes), 'source_filename' => 'Official.pdf', 'version' => 1,
            'is_active' => true, 'created_by' => $this->admin->id])->save();
        $field = $template->fields()->create(['field_name' => 'resident_name', 'label' => 'Full Name', 'source' => 'system',
            'field_type' => 'text', 'is_required' => false, 'sort_order' => 0]);
        $field->positions()->create(['page_number' => 1, 'x_position' => 72, 'y_position' => 120, 'width' => 300, 'height' => 30,
            'font_size' => 14, 'alignment' => 'center', 'text_behavior' => 'auto_resize']);

        return $service;
    }

    public function test_services_list_shows_setup_completeness_request_count_and_search(): void
    {
        $this->readyService();
        Service::create(['name' => 'Indigency Certificate', 'fee_amount' => '0.00', 'is_active' => false]);
        Service::create(['name' => 'Residency Certificate', 'is_active' => true]);

        $this->get(route('admin.services.index'))->assertOk()
            ->assertSee('<title>Services &amp; documents · Barangay Calayo</title>', false)
            ->assertSee('New service')->assertSee('data-setup-readiness', false)
            ->assertSeeInOrder(['Barangay Clearance', 'Ready', 'Requests', 'Dynamic printing ready'])
            ->assertSeeInOrder(['Indigency Certificate', 'Needs: requirements / document', 'Manual processing'])
            ->assertSeeInOrder(['Residency Certificate', 'Needs: fee / requirements / document', 'Fee setup required']);

        $this->get(route('admin.services.index', ['search' => 'indigency']))->assertOk()
            ->assertSee('Indigency Certificate')->assertDontSee('Barangay Clearance')->assertSee('Clear search');
        $this->get(route('admin.services.index', ['search' => 'nothing like this']))->assertOk()->assertSee('No services match your search');
    }

    public function test_manual_publication_requires_explicit_confirmation(): void
    {
        $service = Service::create(['name' => 'Indigency Certificate', 'fee_amount' => '0.00', 'is_active' => false]);

        $this->get(route('admin.services.index'))->assertOk()
            ->assertSee('Review &amp; publish', false);
        $this->patch(route('admin.services.status', $service), ['is_active' => '1'])->assertSessionHasErrors('is_active');
        $this->assertFalse($service->fresh()->is_active);
        $this->patch(route('admin.services.status', $service), ['is_active' => '1', 'confirm_setup' => '1'])->assertRedirect(route('admin.services.index'));
        $this->assertTrue($service->fresh()->is_active);
        $this->patch(route('admin.services.status', $service), ['is_active' => '0', 'next' => 'review'])
            ->assertRedirect(route('admin.services.certificates.index', $service));
        $this->patch(route('admin.services.status', $service), ['is_active' => '1', 'next' => 'elsewhere'])->assertSessionHasErrors('next');
    }

    public function test_the_stepper_marks_the_current_step_on_create_and_every_edit_step(): void
    {
        $this->get(route('admin.services.create'))->assertOk()
            ->assertSee('<h1>New service</h1>', false)->assertSee('Step 1 of 4 · Details &amp; fee', false)
            ->assertSee('aria-current="step"', false)->assertSee('Create and continue')
            ->assertDontSee(route('admin.services.index').'/', false);

        $service = $this->readyService();
        $steps = [1 => 'admin.services.edit', 2 => 'admin.services.requirements.index', 3 => 'admin.services.document-configuration.index', 4 => 'admin.services.certificates.index'];
        $labels = [1 => 'Details &amp; fee', 2 => 'Requirements', 3 => 'Document', 4 => 'Review &amp; publish'];
        foreach ($steps as $number => $route) {
            $response = $this->get(route($route, $service))->assertOk()
                ->assertSee('<h1>Barangay Clearance</h1>', false)
                ->assertSee('<title>Barangay Clearance · Barangay Calayo</title>', false)
                ->assertSee('Services &amp; documents</a>', false)
                ->assertSee('Step '.$number.' of 4 · '.$labels[$number], false)
                ->assertSee('data-setup-current="'.$number.'"', false)
                ->assertSee('data-setup-checklist', false);
            $this->assertSame(1, substr_count($response->getContent(), 'aria-current="step"'));
            foreach ($steps as $other => $otherRoute) {
                if ($other !== $number) {
                    $response->assertSee('href="'.route($otherRoute, $service).'"', false);
                }
            }
        }
        $this->get(route('admin.services.requirements.create', $service))->assertOk()->assertSee('data-setup-current="2"', false);
        $this->get(route('admin.services.document-fields.create', $service))->assertOk()->assertSee('data-setup-current="3"', false);
        $this->get(route('admin.services.document-layout.edit', $service))->assertOk()->assertSee('data-setup-current="3"', false);
    }

    public function test_save_and_continue_opens_the_next_step_and_plain_saves_keep_the_list(): void
    {
        $this->post(route('admin.services.store'), ['name' => 'Barangay ID', 'fee_amount' => '25.00', 'next' => 'requirements'])
            ->assertRedirect(route('admin.services.requirements.index', Service::where('name', 'Barangay ID')->sole()));
        $service = Service::where('name', 'Barangay ID')->sole();
        $this->assertFalse($service->is_active);
        $revision = fn () => app(ConfigurationAudit::class)->revision($service->fresh());
        $this->put(route('admin.services.update', $service), ['edit_revision' => $revision(), 'name' => 'Barangay ID', 'fee_amount' => '25.00', 'next' => 'document'])
            ->assertRedirect(route('admin.services.document-configuration.index', $service));
        $this->put(route('admin.services.update', $service), ['edit_revision' => $revision(), 'name' => 'Barangay ID', 'fee_amount' => '25.00'])
            ->assertRedirect(route('admin.services.index'));
        $this->put(route('admin.services.update', $service), ['edit_revision' => $revision(), 'name' => 'Barangay ID', 'fee_amount' => '25.00', 'next' => 'index'])
            ->assertSessionHasErrors('next');
    }

    public function test_review_step_shows_the_summary_publish_action_and_the_sample_preview(): void
    {
        $service = $this->readyService();

        $response = $this->get(route('admin.services.certificates.index', $service))->assertOk()
            ->assertSee('data-setup-summary', false)
            ->assertSeeInOrder(['Service', 'Barangay Clearance', 'Fee', '₱50.00', 'Requirements', 'Valid ID', 'Required', 'Certificate', 'Dynamic printing ready'])
            ->assertSee('Active: residents can request it')
            ->assertSee('name="next" value="review"', false)
            ->assertSee('data-certificate-sample', false)
            ->assertSee(route('admin.services.template.preview', $service), false)
            ->assertSee('Preview Blank Template')->assertSee('Official Certificate PDF');
        preg_match('/<script type="application\/json" data-sample-data>(.*?)<\/script>/s', $response->getContent(), $match);
        $this->assertSame(route('admin.services.document-layout.pdf', [$service, 'revision' => $service->dynamicDocumentTemplate->source_revision]),
            json_decode(html_entity_decode($match[1]), true)['pdf_url']);

        $draft = Service::create(['name' => 'Draft Service', 'fee_amount' => '10.00', 'is_active' => false]);
        $this->get(route('admin.services.certificates.index', $draft))->assertOk()
            ->assertDontSee('data-certificate-sample', false)->assertSee('Needs: requirements / document')
            ->assertSee('Publish service')->assertSee('data-confirm="Activate Draft Service?"', false);
    }

    public function test_preview_and_pdf_read_the_same_layout_and_typography_values(): void
    {
        $service = $this->readyService();
        $typography = CertificateTypography::forBrowser();

        foreach ([route('admin.services.document-layout.edit', $service), route('admin.services.certificates.index', $service)] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            preg_match('/<script type="application\/json" data-(?:designer|sample)-data>(.*?)<\/script>/s', $html, $match);
            $data = json_decode(html_entity_decode($match[1]), true, flags: JSON_THROW_ON_ERROR);
            $this->assertEquals($typography, $data['typography']);
            $saved = $service->dynamicDocumentTemplate->fields()->sole()->positions()->sole();
            $placement = collect($data['placements'])->sole();
            foreach (['page_number', 'x_position', 'y_position', 'width', 'height', 'font_size', 'alignment', 'text_behavior'] as $key) {
                $this->assertEquals($saved->{$key}, $placement[$key], $key);
            }
            $this->assertSame('Juan Santos Dela Cruz Jr.', collect($data['fields'])->firstWhere('name', 'resident_name')['sample']);
        }
        $this->assertSame(CertificateTypography::MIN_SIZE, $typography['min_size']);
        $this->assertSame(CertificateTypography::LINE_HEIGHT, $typography['line_height']);
    }

    public function test_destructive_actions_use_the_shared_confirm_dialog_with_the_same_server_fields(): void
    {
        $service = $this->readyService();
        $requirement = $service->serviceRequirements()->sole();

        $requirements = $this->get(route('admin.services.requirements.index', $service))->assertOk()
            ->assertSee('data-confirm="Delete requirement?"', false)
            ->assertSee('action="'.route('admin.services.requirements.destroy', [$service, $requirement]).'"', false)
            ->assertDontSee('data-bs-toggle="modal"', false)->assertDontSee('hidden.bs.modal', false);
        $this->assertStringNotContainsString('requirement-delete-modal', $requirements->getContent());

        $this->get(route('admin.services.document-configuration.index', $service))->assertOk()
            ->assertSee('data-confirm="Remove the certificate PDF?"', false)
            ->assertSee('name="confirm_removal" value="" data-confirm-value="1"', false)
            ->assertSee('name="template_revision" value="'.$service->documentTemplate->revision().'"', false)
            ->assertSee('data-confirm="Delete Full Name?"', false);

        $this->delete(route('admin.services.template.destroy', $service), ['confirm_removal' => '1', 'next' => 'document',
            'template_id' => $service->documentTemplate->id, 'template_revision' => $service->documentTemplate->revision()])
            ->assertRedirect(route('admin.services.document-configuration.index', $service));
        $this->assertNull($service->fresh()->documentTemplate);
    }

    public function test_sitios_show_badges_search_and_only_unused_sitios_can_be_deleted_through_the_dialog(): void
    {
        $used = tap(new Sitio, fn (Sitio $sitio) => $sitio->forceFill(['name' => 'Sitio Ilaya', 'is_active' => true])->save());
        $unused = tap(new Sitio, fn (Sitio $sitio) => $sitio->forceFill(['name' => 'Sitio Ibaba', 'is_active' => false])->save());
        $resident = User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true]);
        (new ResidentProfile)->forceFill(['user_id' => $resident->id, 'sitio_id' => $used->id])->save();

        $page = $this->get(route('admin.sitios.index'))->assertOk()
            ->assertSee('<h1>Sitios</h1>', false)->assertSeeInOrder(['Sitio Ibaba', '0 residents', 'Inactive', 'Sitio Ilaya', '1 resident', 'Active'])
            ->assertSee('data-confirm="Delete Sitio Ibaba?"', false)->assertDontSee('Delete sitio Sitio Ilaya')
            ->assertSee('Used by 1 resident — deactivate instead')->assertSee('data-confirm="Deactivate Sitio Ilaya?"', false)
            // Add and Rename are small dialogs; Rename shows its address note before "Save name".
            ->assertSee('<dialog class="st-dialog" id="sitio-add"', false)->assertSee('id="sitio-rename-'.$used->id.'"', false)
            ->assertSee('href="#sitio-add" data-dialog-open="sitio-add"', false)->assertDontSee('A sitio that residents use cannot be deleted.');
        foreach (['confirm_status', 'confirm_delete'] as $field) {
            $page->assertSee('name="'.$field.'" value="" data-confirm-value="1"', false);
        }
        $this->get(route('admin.sitios.index', ['search' => 'ilaya']))->assertOk()->assertSee('Sitio Ilaya')->assertDontSee('Sitio Ibaba');

        $this->delete(route('admin.sitios.destroy', $unused), ['confirm_delete' => ''])->assertSessionHasErrors('confirm_delete');
        $this->delete(route('admin.sitios.destroy', $unused), ['confirm_delete' => '1'])->assertRedirect(route('admin.sitios.index'));
        $this->assertNull($unused->fresh());
    }

    public function test_sitio_add_and_rename_dialogs_keep_the_server_rules_and_reopen_after_a_failed_save(): void
    {
        $hulo = tap(new Sitio, fn (Sitio $sitio) => $sitio->forceFill(['name' => 'Hulo', 'is_active' => true])->save());
        $this->get(route('admin.sitios.index'))->assertOk()->assertSee('The sitios residents choose for their address.')
            ->assertSee('data-sitio-filter', false)->assertDontSee('>Search</button>', false)->assertDontSee('data-dialog-autoopen', false)
            ->assertSee('<th scope="col">Residents</th>', false)->assertSee('No resident uses this sitio yet.');

        $this->from(route('admin.sitios.index'))->post(route('admin.sitios.store'), ['name' => 'hulo'])
            ->assertSessionHasErrors(['name' => 'A sitio with this name already exists.']);
        $this->get(route('admin.sitios.index'))->assertSee('id="sitio-add" aria-labelledby="sitio-add-title"  data-dialog-autoopen', false)
            ->assertSee('A sitio with this name already exists.');

        $this->post(route('admin.sitios.store'), ['name' => 'Ilaya'])->assertRedirect(route('admin.sitios.index'))->assertSessionHas('status', 'Sitio added.');
        $ilaya = Sitio::where('name', 'Ilaya')->sole();

        $this->from(route('admin.sitios.index'))->patch(route('admin.sitios.update', $hulo), ['name' => 'Ilaya', 'confirm_rename' => '1', 'sitio_form' => 'rename-'.$hulo->id])
            ->assertSessionHasErrors('name');
        $this->get(route('admin.sitios.index'))->assertSee('id="sitio-rename-'.$hulo->id.'" aria-labelledby="sitio-rename-title-'.$hulo->id.'"  data-dialog-autoopen', false);
        $this->patch(route('admin.sitios.update', $hulo), ['name' => 'Hulo Proper'])->assertSessionHasErrors('confirm_rename');
        $this->patch(route('admin.sitios.update', $hulo), ['name' => 'Hulo Proper', 'confirm_rename' => '1', 'sitio_form' => 'rename-'.$hulo->id])->assertSessionHasNoErrors();
        $this->assertSame('Hulo Proper', $hulo->fresh()->name);
        $this->assertNotNull($ilaya->fresh());
    }

    public function test_office_hours_has_no_sidebar_entry_and_its_links_land_on_the_schedules_section(): void
    {
        $labels = collect(config('navigation.admin'))->flatten(1)->pluck('label');
        $this->assertNotContains('Office hours', $labels);
        $this->assertContains('Schedules', $labels);

        $calendar = $this->get(route('admin.schedules.calendar'))->assertOk()->assertSee('<h1>Schedules</h1>', false)
            ->assertSee('<section id="office-hours"', false);
        $navigation = view('components.app-navigation', ['groups' => config('navigation.admin'), 'roleLabel' => 'Admin'])->render();
        $this->assertStringNotContainsString('#office-hours', $navigation);
        $this->assertStringNotContainsString('>Office hours<', $navigation);
        // The setup notice still opens the Office hours section of Schedules.
        $this->get(route('admin.home'))->assertOk()->assertSee(route('admin.schedules.calendar').'#office-hours', false);
    }
}
