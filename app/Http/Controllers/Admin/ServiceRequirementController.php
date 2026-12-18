<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveServiceRequirementRequest;
use App\Models\Service;
use App\Models\ServiceRequirement;
use App\Services\AccountEligibility;
use App\Services\ConfigurationAudit;
use App\Services\ServiceSetupStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** CRUD ng requirements ng isang service (step 2 ng Service setup). */
class ServiceRequirementController extends Controller
{
    /** Listahan ng requirements. */
    public function index(Service $service, ServiceSetupStatus $setup): View
    {
        return view('admin.requirements.index', [
            ...$this->shellData($service->name), 'setup' => $setup->setup($service, 2),
            'service' => $service, 'requirement' => new ServiceRequirement(['is_required' => true]),
            'requirements' => $service->serviceRequirements()->withExists('attachments')->alphabetical()->paginate(15),
        ]);
    }

    /** Form para sa bagong requirement. */
    public function create(Service $service, ServiceSetupStatus $setup): View
    {
        return view('admin.requirements.form', [
            ...$this->shellData($service->name), 'setup' => $setup->setup($service, 2),
            'service' => $service,
            'requirement' => new ServiceRequirement(['is_required' => true]),
        ]);
    }

    /** Sine-save ang requirement. */
    public function store(SaveServiceRequirementRequest $request, Service $service): RedirectResponse
    {
        DB::transaction(function () use ($request, $service) {
            app(AccountEligibility::class)->lock($request->user(), UserRole::Admin);
            Service::lockForUpdate()->findOrFail($service->id);
            $requirement = $service->serviceRequirements()->create($request->safe()->only(['name', 'description', 'is_required']));
            $audit = app(ConfigurationAudit::class);
            $audit->record($request->user(), $requirement, 'created', [], $audit->values($requirement));
        });

        return to_route('admin.services.requirements.index', $service)->with('status', 'Requirement added successfully.');
    }

    /** Form para baguhin ang requirement. */
    public function edit(Service $service, ServiceRequirement $serviceRequirement, ServiceSetupStatus $setup): View
    {
        return view('admin.requirements.form', [
            ...$this->shellData($service->name), 'setup' => $setup->setup($service, 2), 'service' => $service, 'requirement' => $serviceRequirement,
        ]);
    }

    /** Sine-save ang binagong requirement. */
    public function update(SaveServiceRequirementRequest $request, Service $service, ServiceRequirement $serviceRequirement): RedirectResponse
    {
        DB::transaction(function () use ($request, $service, $serviceRequirement) {
            app(AccountEligibility::class)->lock($request->user(), UserRole::Admin);
            Service::lockForUpdate()->findOrFail($service->id);
            $locked = $service->serviceRequirements()->lockForUpdate()->findOrFail($serviceRequirement->id);
            $audit = app(ConfigurationAudit::class);
            $old = $audit->values($locked);
            $locked->update($request->safe()->only(['name', 'description', 'is_required']));
            $audit->record($request->user(), $locked, 'updated', $old, $audit->values($locked));
        });

        return to_route('admin.services.requirements.index', $service)->with('status', 'Requirement updated successfully.');
    }

    /** Binubura ang requirement. */
    public function destroy(Request $request, Service $service, ServiceRequirement $serviceRequirement): RedirectResponse
    {
        $deleted = DB::transaction(function () use ($request, $service, $serviceRequirement): bool {
            app(AccountEligibility::class)->lock($request->user(), UserRole::Admin);
            Service::lockForUpdate()->findOrFail($service->id);
            $requirement = $service->serviceRequirements()->whereKey($serviceRequirement->id)->lockForUpdate()->firstOrFail();
            if ($requirement->attachments()->exists()) {
                return false;
            }
            $audit = app(ConfigurationAudit::class);
            $old = $audit->values($requirement);
            $requirement->delete();
            $audit->record($request->user(), $requirement, 'deleted', $old, []);

            return true;
        });

        $redirect = to_route('admin.services.requirements.index', $service);

        return $deleted
            ? $redirect->with('status', 'Requirement deleted. The service and other requirements are unchanged.')
            : $redirect->withErrors(['requirement' => 'This requirement cannot be deleted because it is linked to an existing attachment.']);
    }

    private function shellData(string $heading): array
    {
        return [
            'roleLabel' => 'Admin', 'navigation' => config('navigation.admin'),
            'dashboardDate' => now('Asia/Manila'), 'pageTitle' => $heading,
            'pageHeading' => $heading, 'pageSection' => 'Services & documents',
        ];
    }
}
