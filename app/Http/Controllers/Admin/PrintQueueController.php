<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\MarkPrintedReadyRequest;
use App\Http\Requests\Admin\PrintDayRequest;
use App\Services\CertificatePrints;
use App\Services\PrintQueue;
use App\Services\ReservationTransitions;
use App\View\Presenters\PrintQueuePresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/** "Print today": sino ang darating sa isang araw, ano ang ipi-print ngayon at ano ang puwedeng hintayin. */
class PrintQueueController extends Controller
{
    /** Ipinapakita ang print list ng napiling araw. */
    public function index(PrintDayRequest $request, PrintQueue $queue): Response
    {
        return response()->view('admin.print-queue.index', [
            'roleLabel' => 'Admin', 'navigation' => config('navigation.admin'), 'dashboardDate' => now('Asia/Manila'),
            'pageTitle' => 'Print today', 'pageHeading' => 'Print today', 'pageSection' => 'Daily work',
            'page' => new PrintQueuePresenter($queue->day($request->day())),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** Isang pinagsamang PDF para sa main list ng araw, binubuksan sa normal na print view. */
    public function print(PrintDayRequest $request, CertificatePrints $prints): RedirectResponse
    {
        $result = $prints->printAll($request->user(), $request->day());
        if ($result['token'] === null) {
            return $this->back($request)->withErrors(['print' => $result['problems'] ?: ['There is nothing to print for this day.']]);
        }

        return to_route('admin.certificates.print.show', $result['token'])
            ->with('printProblems', $result['problems'])->with('printLeft', $result['left']);
    }

    /** Ginagawang Ready for Pickup ang mga na-print na. */
    public function ready(MarkPrintedReadyRequest $request, ReservationTransitions $transitions): RedirectResponse
    {
        $count = $transitions->markReady($request->user(), $request->reservationIds());

        return $this->back($request)->with('status', match ($count) {
            0 => 'Nothing changed. These requests are no longer Approved.',
            1 => '1 request is now Ready for Pickup. The resident was notified.',
            default => $count.' requests are now Ready for Pickup. The residents were notified.',
        });
    }

    private function back(PrintDayRequest $request): RedirectResponse
    {
        return to_route('admin.print-queue.index', $request->day()->isSameDay(now('Asia/Manila')) ? [] : ['date' => $request->day()->toDateString()]);
    }
}
