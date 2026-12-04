<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveSitioRequest;
use App\Models\Sitio;
use App\Services\AccountEligibility;
use App\Services\ConfigurationAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Settings > Sitios. Every change is admin-only, in one transaction, and written to the configuration audit. */
class SitioController extends Controller
{
    public function index(): View
    {
        return view('admin.sitios.index', ['roleLabel' => 'Admin', 'navigation' => config('navigation.admin'),
            'dashboardDate' => now('Asia/Manila'), 'pageTitle' => 'Sitios', 'pageHeading' => 'Sitios', 'pageSection' => 'Settings',
            'sitios' => Sitio::withCount('residentProfiles')->ordered()->get()]);
    }

    public function store(SaveSitioRequest $request, ConfigurationAudit $audit): RedirectResponse
    {
        $data = $request->validated();
        DB::transaction(function () use ($request, $data, $audit) {
            app(AccountEligibility::class)->lock($request->user(), UserRole::Admin);
            $sitio = new Sitio;
            $sitio->forceFill(['name' => $data['name'], 'is_active' => true,
                'sort_order' => $data['sort_order'] ?? ((int) Sitio::max('sort_order') + 1)])->save();
            $audit->record($request->user(), $sitio, 'created', [], $audit->values($sitio));
        });

        return to_route('admin.sitios.index')->with('status', 'Sitio added.');
    }

    public function update(SaveSitioRequest $request, Sitio $sitio, ConfigurationAudit $audit): RedirectResponse
    {
        $data = $request->validated();
        $renamed = DB::transaction(function () use ($request, $sitio, $data, $audit): int {
            app(AccountEligibility::class)->lock($request->user(), UserRole::Admin);
            $locked = Sitio::lockForUpdate()->findOrFail($sitio->id);
            $old = $audit->values($locked);
            $nameChanged = $locked->name !== $data['name'];
            $locked->forceFill(['name' => $data['name'], 'sort_order' => $data['sort_order'] ?? $locked->sort_order])->save();
            $audit->record($request->user(), $locked, 'updated', $old, $audit->values($locked));

            return $nameChanged ? $locked->recomputeResidentAddresses() : 0;
        });

        return to_route('admin.sitios.index')->with('status', $renamed > 0
            ? 'Sitio saved. The address of '.$renamed.' '.($renamed === 1 ? 'resident was' : 'residents were').' updated; existing requests and certificates keep their original address.'
            : 'Sitio saved.');
    }

    public function updateStatus(Request $request, Sitio $sitio, ConfigurationAudit $audit): RedirectResponse
    {
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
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

    public function destroy(Request $request, Sitio $sitio, ConfigurationAudit $audit): RedirectResponse
    {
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
