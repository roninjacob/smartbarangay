<?php

namespace App\Http\Controllers\Concerns;

use App\Enums\ReservationStatus;
use App\Models\MessageThread;
use App\Models\Reservation;
use App\Models\User;
use App\Services\MessageThreads;
use App\View\Presenters\MessageThreadPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Opening a conversation on a page, and its live update. Both mark it as read by the viewer's side. */
trait ShowsMessages
{
    private function conversation(User $viewer, User $resident, ?Reservation $reservation, int $after = 0): MessageThreadPresenter
    {
        $thread = $resident->messageThread($reservation);
        $messages = $thread?->messages()->where('id', '>', $after)->with('sender:id,name')->get() ?? collect();
        $thread?->setRelation('reservation', $reservation);
        $readBefore = $thread?->{MessageThread::readColumn($viewer->role)} ?? 0;
        app(MessageThreads::class)->markRead($thread, $viewer);

        return new MessageThreadPresenter($viewer, $resident, $reservation, $thread, $messages,
            $reservation === null || in_array($reservation->status, ReservationStatus::occupyingStatuses(), true), $readBefore);
    }

    private function newMessages(Request $request, User $resident, ?Reservation $reservation): JsonResponse
    {
        $after = max(0, $request->integer('after'));
        $conversation = $this->conversation($request->user(), $resident, $reservation, $after);

        return response()->json(['messages' => $conversation->rows(), 'open' => $conversation->isOpen()])
            ->header('Cache-Control', 'private, no-store');
    }
}
