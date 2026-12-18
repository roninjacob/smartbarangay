<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CertificatePrintRenderer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Print view ng mga certificate (isa o marami) gamit ang print token. */
class CertificatePrintController extends Controller
{
    /** Ipinapakita ang print page ng certificates. */
    public function show(Request $request, string $token, CertificatePrintRenderer $renderer): Response
    {
        try {
            $artifact = $renderer->artifact($token, $request->user(), withPdf: false);
        } catch (HttpException $exception) {
            return $this->unavailable($exception);
        }

        $batch = isset($artifact['batch']);
        [$title, $section, $subtitle, $backUrl] = match (true) {
            $batch => ['Print Certificates', 'Daily work', count($artifact['batch']).' certificates', route('admin.print-queue.index')],
            $artifact['reservation_id'] !== null => ['Print Certificate', 'Requests', 'Request #'.$artifact['reservation_id'], route('admin.reservations.show', $artifact['reservation_id'])],
            default => ['Print Blank Template', 'Services & documents', 'Blank copy', route('admin.services.certificates.index', $artifact['service_id'])],
        };

        return response()->view('admin.certificates.print', [...$this->shell($title, $section), 'batch' => $batch,
            'subtitle' => $subtitle.' · Barangay Calayo · Nasugbu, Batangas', 'backUrl' => $backUrl, 'artifact' => $artifact, 'token' => $token,
            'preview' => ['kind' => 'pdf', 'url' => route('admin.certificates.print.pdf', $token), 'prepared' => true], 'printDocument' => true])
            ->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff');
    }

    /** Ibinibigay ang pinagsamang PDF na ipi-print. */
    public function pdf(Request $request, string $token, CertificatePrintRenderer $renderer): Response
    {
        try {
            $artifact = $renderer->artifact($token, $request->user());
        } catch (HttpException $exception) {
            return $this->unavailable($exception);
        }

        return response($artifact['pdf'])->header('Content-Type', 'application/pdf')->header('Content-Disposition', 'inline; filename="Certificate.pdf"')
            ->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff')->header('Content-Security-Policy', "default-src 'none'; frame-ancestors 'self'; sandbox");
    }

    private function unavailable(HttpException $exception): Response
    {
        if ($exception->getStatusCode() !== 410) {
            throw $exception;
        }

        return response()->view('admin.certificates.unavailable', [...$this->shell('Print link unavailable', 'Requests'), 'message' => CertificatePrintRenderer::OBSOLETE], 410)
            ->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff');
    }

    /** Admin shell sa paligid ng print page; tinatago ito ng print CSS kaya certificate lang ang napi-print. */
    private function shell(string $heading, string $section): array
    {
        return ['roleLabel' => 'Admin', 'navigation' => config('navigation.admin'), 'dashboardDate' => now('Asia/Manila'),
            'pageTitle' => $heading, 'pageHeading' => $heading, 'pageSection' => $section];
    }
}
