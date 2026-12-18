<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Services\CertificatePreview;
use App\Services\DocumentSystemFields;
use App\Services\GeneratedReservationDocuments;
use App\Services\ServiceSetupStatus;
use App\View\Presenters\DocumentDesignerPresenter;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Step 4 ng Service setup: review at sample ng certificate. */
class ServiceCertificateController extends Controller
{
    /** Ipinapakita ang review page at sample preview. */
    public function index(Request $request, Service $service, CertificatePreview $preview, GeneratedReservationDocuments $generated, ServiceSetupStatus $status): View
    {
        $data = $request->validate(['reservation' => ['nullable', 'integer', Rule::exists('reservations', 'id')
            ->where('service_id', $service->id)->where('status', ReservationStatus::Approved->value)]]);
        $setup = $status->setup($service, 4);
        // Pinapatong ng sample preview ang naka-save na layout sa official PDF, kapag ready na ang automatic filling.
        $designer = $setup->done(3) ? new DocumentDesignerPresenter($service, $service->dynamicDocumentTemplate->load('fields.positions'),
            app(DocumentSystemFields::class)->samples()) : null;
        $reservations = $service->reservations()->with(['user', 'schedule', 'document'])
            ->withStatus(ReservationStatus::Approved->value)
            ->when($data['reservation'] ?? null, fn ($query, $id) => $query->whereKey($id))
            ->oldestFirst()->paginate(15)->withQueryString();

        return view('admin.services.certificates', [
            'roleLabel' => 'Admin', 'navigation' => config('navigation.admin'), 'dashboardDate' => now('Asia/Manila'),
            'pageTitle' => $service->name, 'pageHeading' => $service->name, 'pageSection' => 'Services & documents',
            'setup' => $setup, 'service' => $service, 'requirements' => $service->serviceRequirements()->alphabetical()->get(),
            'sampleData' => $designer?->data(), 'reservations' => $reservations, 'selected' => $data['reservation'] ?? null,
            'preview' => $preview->service($service),
            'certificateStates' => $reservations->getCollection()->mapWithKeys(fn ($reservation) => [$reservation->id => $generated->availability($reservation)]),
        ]);
    }
}
