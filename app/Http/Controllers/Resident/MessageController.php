<?php

namespace App\Http\Controllers\Resident;

use App\Enums\UserRole;
use App\Http\Controllers\Concerns\ShowsMessages;
use App\Http\Controllers\Controller;
use App\Http\Requests\SendMessageRequest;
use App\Services\MessageThreads;
use App\View\Presenters\ResidentMessagesPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Messages ng resident tungkol sa sarili niyang requests at residency. 404 kapag hindi kanya o wala. */
class MessageController extends Controller
{
    use ShowsMessages;

    public const SENT = 'Your message was sent to the barangay office.';

    /** Lahat ng conversation ng resident sa isang page. */
    public function index(Request $request): View
    {
        $threads = $request->user()->messageThreads()->residentOrder()->withUnreadCount(UserRole::Resident)
            ->with(['reservation.service:id,name', 'latestMessage'])->paginate(15);

        return view('resident.messages.index', [
            'roleLabel' => 'Resident', 'navigation' => config('navigation.resident'), 'dashboardDate' => now('Asia/Manila'),
            'pageTitle' => 'Messages', 'pageHeading' => 'Messages', 'pageSection' => 'Messages',
            'threads' => $threads, 'inbox' => new ResidentMessagesPresenter($threads),
        ]);
    }

    /** JSON ng bagong messages ng conversation ng request. */
    public function reservation(Request $request, int $reservation): JsonResponse
    {
        return $this->newMessages($request, $request->user(), $request->user()->reservations()->findOrFail($reservation));
    }

    /** Nagpapadala ng message tungkol sa request. */
    public function storeForReservation(SendMessageRequest $request, int $reservation, MessageThreads $threads): RedirectResponse
    {
        $threads->aboutReservation($request->user(), $reservation, $request->validated('body'));

        return redirect()->to(route('resident.reservations.show', $reservation).'#messages')->with('status', self::SENT);
    }

    /** JSON ng bagong messages tungkol sa residency. */
    public function residency(Request $request): JsonResponse
    {
        return $this->newMessages($request, $request->user(), null);
    }

    /** Nagpapadala ng message tungkol sa residency. */
    public function storeForResidency(SendMessageRequest $request, MessageThreads $threads): RedirectResponse
    {
        $threads->aboutResidency($request->user(), $request->user()->id, $request->validated('body'));

        return redirect()->to(route('resident.profile.edit').'#messages')->with('status', self::SENT);
    }
}
