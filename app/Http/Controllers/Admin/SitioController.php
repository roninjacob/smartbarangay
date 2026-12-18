<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveSitioRequest;
use App\Models\Sitio;
use App\Services\AccountEligibility;
use App\Services\ConfigurationAudit;
use App\View\Presenters\SitioListPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Settings > Sitios. Admin lang, iisang transaction ang bawat palit, at naka-record sa configuration audit. */
class SitioController extends Controller
{
    /** Listahan ng sitios. */
    public function index(Request $request): View
    {
        $search = $request->validate(['search' => ['nullable', 'string', 'max:80']])['search'] ?? '';
        $failedForm = $request->session()->get('errors')?->has('name')
            ? (preg_match('/\Arename-\d+\z/', (string) $request->old('sitio_form')) ? $request->old('sitio_form') : 'add') : null;
        $list = new SitioListPresenter(Sitio::withCount('residentProfiles')->search($search)->ordered()->get(),
            ['all' => Sitio::count(), 'active' => Sitio::active()->count()], $failedForm);

        return view('admin.sitios.index', ['roleLabel' => 'Admin', 'navigation' => config('navigation.admin'),
            'dashboardDate' => now('Asia/Manila'), 'pageTitle' => 'Sitios', 'pageHeading' => 'Sitios', 'pageSection' => 'Settings',
            'sitios' => $list->rows(), 'summary' => $list->summary(), 'reopen' => $list->reopen(), 'search' => $search]);
    }

    /** Nagdadagdag ng sitio. */
    public function store(SaveSitioRequest $request, ConfigurationAudit $audit): RedirectResponse
    {
        $data = $request->validated();
        DB::transaction(function () use ($request, $data, $audit) {
            app(AccountEligibility::class)->lock($request->user(), UserRole::Admin);
            $sitio = new Sitio;
            $sitio->forceFill(['name' => $data['name'], 'is_active' => true])->save();
            $audit->record($request->user(), $sitio, 'created', [], $audit->values($sitio));
        });

        return to_route('admin.sitios.index')->with('status', 'Sitio added.');
    }

    /** Nire-rename ang sitio at ina-update ang address ng residents. */
    public function update(SaveSitioRequest $request, Sitio $sitio, ConfigurationAudit $audit): RedirectResponse
    {
        $data = $request->validated();
        $renamed = DB::transaction(function () use ($request, $sitio, $data, $audit): int {
            app(AccountEligibility::class)->lock($request->user(), UserRole::Admin);
            $locked = Sitio::lockForUpdate()->findOrFail($sitio->id);
            $old = $audit->values($locked);
            $nameChanged = $locked->name !== $data['name'];
            $locked->forceFill(['name' => $data['name']])->save();
            $audit->record($request->user(), $locked, 'updated', $old, $audit->values($locked));

            return $nameChanged ? $locked->recomputeResidentAddresses() : 0;
        });

        return to_route('admin.sitios.index')->with('status', $renamed > 0
            ? 'Sitio saved. The address of '.$renamed.' '.($renamed === 1 ? 'resident was' : 'residents were').' updated; existing requests and certificates keep their original address.'
            : 'Sitio saved.');
    }

    /** Ino-on o ino-off ang sitio. */
    public function updateStatus(Request $request, Sitio $sitio, ConfigurationAudit $audit): RedirectResponse
    {
        $data = $request->validate(['is_active' => ['required', 'boolean'], 'confirm_status' => ['required', 'accepted']]);
        DB::transaction(function () use ($request, $sitio, $data, $audit) {
            app(AccountEligibility::class)->lock($request->user(), UserRole::Admin);
            $locked = Sitio::lockForUpdate()->findOrFail($sitio->id);
            $old = $audit->values($locked);
            $locked->forceFill(['is_active' => (bool) $data['is_active']])->save();
            $audit->record($request->user(), $locked, 'updated', $old, $audit->values($locked));
        });

        return to_route('admin.sitios.index')->with('status', $data['is_active']
            ? 'Sitio activated.' : 'Sitio deactivated. Residents already in it keep it; it is no longer offered to others.');
    }

    /** Binubura ang sitio na walang gumagamit. */
    public function destroy(Request $request, Sitio $sitio, ConfigurationAudit $audit): RedirectResponse
    {
        $request->validate(['confirm_delete' => ['required', 'accepted']]);
        DB::transaction(function () use ($request, $sitio, $audit) {
            app(AccountEligibility::class)->lock($request->user(), UserRole::Admin);
            $locked = Sitio::lockForUpdate()->findOrFail($sitio->id);
            if ($locked->residentProfiles()->exists()) {
                throw ValidationException::withMessages(['sitio' => 'Residents use this sitio. Deactivate it instead.']);
            }
            $old = $audit->values($locked);
            $locked->delete();
            $audit->record($request->user(), $locked, 'deleted', $old, []);
        });

        return to_route('admin.sitios.index')->with('status', 'Sitio deleted.');
    }
}
