<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CertificatePrintRenderer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

class CertificatePrintController extends Controller
{
    public function show(Request $request, string $token, CertificatePrintRenderer $renderer): Response
    {
        try {
            $artifact = $renderer->artifact($token, $request->user());
        } catch (HttpException $exception) {
            return $this->unavailable($exception);
        }

        $title = $artifact['reservation_id'] ? 'Print Certificate' : 'Print Blank Template';

        return response()->view('admin.certificates.print', [...$this->shell($title, $artifact['reservation_id'] ? 'Requests' : 'Services & documents'),
            'artifact' => $artifact, 'token' => $token,
            'preview' => ['kind' => 'pdf', 'url' => route('admin.certificates.print.pdf', $token), 'prepared' => true], 'printDocument' => true])
            ->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff');
    }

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

    /** The admin shell around the print page; print CSS hides it so only the certificate pages print. */
    private function shell(string $heading, string $section): array
    {
        return ['roleLabel' => 'Admin', 'navigation' => config('navigation.admin'), 'dashboardDate' => now('Asia/Manila'),
            'pageTitle' => $heading, 'pageHeading' => $heading, 'pageSection' => $section];
    }
}
