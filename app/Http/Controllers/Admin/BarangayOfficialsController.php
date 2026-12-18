<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateBarangayOfficialsRequest;
use App\Models\BarangaySetting;
use App\Services\ConfigurationAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/** Sine-save ang pangalan ng Punong Barangay at Secretary na lumalabas sa certificates. */
class BarangayOfficialsController extends Controller
{
    /** Sine-save ang mga pangalan at nire-record sa configuration audit. */
    public function update(UpdateBarangayOfficialsRequest $request, ConfigurationAudit $audit): RedirectResponse
    {
        $data = $request->validated();
        DB::transaction(function () use ($request, $data, $audit) {
            foreach (array_keys(BarangaySetting::OFFICIALS) as $key) {
                $setting = BarangaySetting::query()->where('key', $key)->lockForUpdate()->first();
                $created = $setting === null;
                $setting ??= (new BarangaySetting)->forceFill(['key' => $key]);
                $old = $created ? [] : $audit->values($setting);
                $setting->forceFill(['value' => $data[$key]])->save();
                $audit->record($request->user(), $setting, $created ? 'created' : 'updated', $old, $audit->values($setting));
            }
        });

        return to_route('admin.settings.edit')->withFragment('barangay-officials')
            ->with('status', 'The barangay officials have been saved.');
    }
}
