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

/** Messages page (every conversation) and the office side of one conversation. */
class MessageController extends Controller
{
    use ShowsMessages;

    public const SENT = 'Your message was sent to the resident.';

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

    public function reservation(Request $request, Reservation $reservation): JsonResponse
    {
        return $this->newMessages($request, $reservation->user, $reservation);
    }

    public function storeForReservation(SendMessageRequest $request, int $reservation, MessageThreads $threads): RedirectResponse
    {
        $threads->aboutReservation($request->user(), $reservation, $request->validated('body'));

        return redirect()->to(route('admin.reservations.show', $reservation).'#messages')->with('status', self::SENT);
    }

    public function residency(Request $request, User $user): JsonResponse
    {
        abort_unless($user->role === UserRole::Resident, 404);

        return $this->newMessages($request, $user, null);
    }

    public function storeForResidency(SendMessageRequest $request, int $user, MessageThreads $threads): RedirectResponse
    {
        $threads->aboutResidency($request->user(), $user, $request->validated('body'));

        return redirect()->to(route('admin.users.show', $user).'#messages')->with('status', self::SENT);
    }

    public function handled(MessageThread $thread, MessageThreads $threads): RedirectResponse
    {
        $threads->markHandled($thread);

        return back()->with('status', 'Marked as handled. It leaves the "Awaiting reply" list until the resident writes again.');
    }
}
