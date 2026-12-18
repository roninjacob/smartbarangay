<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Concerns\ShowsMessages;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FilterMessageThreadsRequest;
use App\Http\Requests\SendMessageRequest;
use App\Models\MessageThread;
use App\Models\Reservation;
use App\Models\User;
use App\Services\MessageThreads;
use App\View\Presenters\MessageInboxPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Messages page (lahat ng conversation) at ang office side ng isang conversation. */
class MessageController extends Controller
{
    use ShowsMessages;

    public const SENT = 'Your message was sent to the resident.';

    /** Inbox ni admin na may filters. */
    public function index(FilterMessageThreadsRequest $request): View
    {
        $filter = $request->validated('filter') ?? 'all';
        $threads = MessageThread::inboxFilter($filter)->inboxOrder()->withUnreadCount(UserRole::Admin)
            ->with(['resident', 'reservation.service:id,name', 'latestMessage'])->paginate(15)->appends($request->validated());

        return view('admin.messages.index', [
            'roleLabel' => 'Admin', 'navigation' => config('navigation.admin'), 'dashboardDate' => now('Asia/Manila'),
            'pageTitle' => 'Messages', 'pageHeading' => 'Messages', 'pageSection' => 'Messages',
            'threads' => $threads, 'inbox' => new MessageInboxPresenter($threads, $filter, MessageThread::filterCounts()),
        ]);
    }

    /** JSON ng bagong messages ng conversation ng isang request. */
    public function reservation(Request $request, Reservation $reservation): JsonResponse
    {
        return $this->newMessages($request, $reservation->user, $reservation);
    }

    /** Nagpapadala ng message sa conversation ng request. */
    public function storeForReservation(SendMessageRequest $request, int $reservation, MessageThreads $threads): RedirectResponse
    {
        $threads->aboutReservation($request->user(), $reservation, $request->validated('body'));

        return redirect()->to(route('admin.reservations.show', $reservation).'#messages')->with('status', self::SENT);
    }

    /** JSON ng bagong messages ng conversation tungkol sa residency. */
    public function residency(Request $request, User $user): JsonResponse
    {
        abort_unless($user->role === UserRole::Resident, 404);

        return $this->newMessages($request, $user, null);
    }

    /** Nagpapadala ng message tungkol sa residency. */
    public function storeForResidency(SendMessageRequest $request, int $user, MessageThreads $threads): RedirectResponse
    {
        $threads->aboutResidency($request->user(), $user, $request->validated('body'));

        return redirect()->to(route('admin.users.show', $user).'#messages')->with('status', self::SENT);
    }

    /** Minamarkahang tapos na ang conversation. */
    public function handled(MessageThread $thread, MessageThreads $threads): RedirectResponse
    {
        $threads->markHandled($thread);

        return back()->with('status', 'Marked as handled. It leaves the "Awaiting reply" list until the resident writes again.');
    }
}
