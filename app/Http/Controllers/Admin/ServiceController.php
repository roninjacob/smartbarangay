<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveServiceRequest;
use App\Http\Requests\Admin\UpdateServiceStatusRequest;
use App\Models\Service;
use App\Services\AccountEligibility;
use App\Services\ConfigurationAudit;
use App\Services\ServiceDocumentTemplates;
use App\Services\ServiceSetupStatus;
use App\View\Presenters\ServiceSetupPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

/** Services ni admin: listahan, add, edit at on/off. */
class ServiceController extends Controller
{
    /** Listahan ng services kasama ang setup status. */
    public function index(Request $request, ServiceSetupStatus $setup): View
    {
        $filters = $request->validate(['setup' => ['nullable', 'in:fee_missing'], 'search' => ['nullable', 'string', 'max:255']]);
        $services = Service::with(['documentTemplate', 'dynamicDocumentTemplate.fields'])->withCount(['serviceRequirements', 'reservations'])
            ->setupFilter($filters['setup'] ?? null)->search($filters['search'] ?? null)
            ->alphabetical()->paginate(15)->withQueryString();
        $cards = $services->getCollection()->map(fn (Service $service) => [
            'service' => $service, 'setup' => new ServiceSetupPresenter($service, $setup->for($service), 1),
        ]);

        return view('admin.services.index', [
            ...$this->shellData('Services & documents'),
            'services' => $services, 'cards' => $cards, 'setupFilter' => $filters['setup'] ?? null, 'search' => $filters['search'] ?? '',
            'pageCounts' => ['active' => $services->getCollection()->where('is_active', true)->count(),
                'inactive' => $services->getCollection()->where('is_active', false)->count(),
                'ready' => $cards->filter(fn (array $card) => $card['setup']->ready())->count()],
        ]);
    }

    /** Form para sa bagong service. */
    public function create(): View
    {
        return view('admin.services.form', [...$this->shellData('New service'), 'service' => new Service, 'setup' => ServiceSetupPresenter::forNew()]);
    }

    /** Sine-save ang bagong service. */
    public function store(SaveServiceRequest $request, ServiceDocumentTemplates $templates): RedirectResponse
    {
        $newPaths = [];
        $service = null;
        try {
            DB::transaction(function () use ($request, $templates, &$newPaths, &$service) {
                app(AccountEligibility::class)->lock($request->user(), UserRole::Admin);
                $service = Service::create([...$request->safe()->only(['name', 'description', 'fee_amount']), 'is_active' => false]);
                if ($request->hasFile('official_template')) {
                    $templates->replace($service, $request->file('official_template'), $request->user()->id, $newPaths);
                }
                $audit = app(ConfigurationAudit::class);
                $audit->record($request->user(), $service, 'created', [], $audit->values($service));
            });
        } catch (Throwable $exception) {
            $templates->cleanup($newPaths);
            throw $exception;
        }

        return $this->next($request, $service, 'Draft saved. Review and publish it when ready.');
    }

    /** Form para baguhin ang service. */
    public function edit(Service $service, ServiceSetupStatus $setup): View
    {
        return view('admin.services.form', [...$this->shellData($service->name), 'service' => $service,
            'setup' => $setup->setup($service, 1), 'editRevision' => app(ConfigurationAudit::class)->revision($service)]);
    }

    /** Sine-save ang binagong service. */
    public function update(SaveServiceRequest $request, Service $service, ServiceDocumentTemplates $templates): RedirectResponse
    {
        $newPaths = [];
        $previous = null;
        try {
            DB::transaction(function () use ($request, $service, $templates, &$newPaths, &$previous) {
                app(AccountEligibility::class)->lock($request->user(), UserRole::Admin);
                $locked = Service::lockForUpdate()->findOrFail($service->id);
                $audit = app(ConfigurationAudit::class);
                $audit->requireRevision($locked, $request->input('edit_revision'));
                $old = $audit->values($locked);
                $locked->update($request->safe()->only(['name', 'description', 'fee_amount']));
                if ($request->hasFile('official_template')) {
                    $previous = $templates->replace($locked, $request->file('official_template'), $request->user()->id, $newPaths);
                }
                $audit->record($request->user(), $locked, 'updated', $old, $audit->values($locked));
            });
        } catch (Throwable $exception) {
            $templates->cleanup($newPaths);
            throw $exception;
        }
        if ($previous !== null) {
            $templates->cleanup([$previous]);
        }

        return $this->next($request, $service, 'Service updated successfully.');
    }

    /** Ino-on o ino-off ang service. */
    public function updateStatus(UpdateServiceStatusRequest $request, Service $service): RedirectResponse
    {
        DB::transaction(function () use ($request, $service) {
            app(AccountEligibility::class)->lock($request->user(), UserRole::Admin);
            $locked = Service::lockForUpdate()->findOrFail($service->id);
            $audit = app(ConfigurationAudit::class);
            $old = $audit->values($locked);
            if ($request->boolean('is_active') && ! $locked->is_active) {
                $setup = app(ServiceSetupStatus::class)->setup($locked, 4);
                if ($warning = $setup->publishBlock()) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['is_active' => $warning]);
                }
                if (! $setup->ready() && ! $request->boolean('confirm_setup')) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['is_active' => 'Review and confirm the manual setup or missing upload requirements before publishing.']);
                }
            }
            $locked->update(['is_active' => $request->boolean('is_active')]);
            $audit->record($request->user(), $locked, 'updated', $old, $audit->values($locked));
        });

        $message = $request->boolean('is_active') ? 'Service activated.' : 'Service deactivated. Existing records are preserved.';

        return $request->input('next') === 'review'
            ? to_route('admin.services.certificates.index', $service)->with('status', $message)
            : to_route('admin.services.index')->with('status', $message);
    }

    /** Kapag walang "next", bumabalik sa listahan; ang guided setup ang nagpapadala ng pangalan ng susunod na step. */
    private function next(SaveServiceRequest $request, Service $service, string $message): RedirectResponse
    {
        $redirect = match ($request->input('next')) {
            'requirements' => to_route('admin.services.requirements.index', $service),
            'document' => to_route('admin.services.document-configuration.index', $service),
            default => to_route('admin.services.index'),
        };

        return $redirect->with('status', $message);
    }

    private function shellData(string $heading): array
    {
        return [
            'roleLabel' => 'Admin',
            'navigation' => config('navigation.admin'),
            'dashboardDate' => now('Asia/Manila'),
            'pageTitle' => $heading,
            'pageHeading' => $heading,
            'pageSection' => 'Services & documents',
        ];
    }
}
