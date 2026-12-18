<?php

namespace App\View\Composers;

use App\Enums\UserRole;
use App\Services\AdminAttention;
use App\Support\AttentionItem;
use Illuminate\View\View;

/**
 * Nav badges (parehong role) at ang "Needs your attention" popup na isang beses bawat session. Galing sa AdminAttention
 * ang bilang.
 */
class AttentionComposer
{
    public const POPUP_SESSION_KEY = 'admin_attention_popup_pending';

    /** Binabasa pagkatapos ng number sa Messages menu; parehong salita ang gamit ng update bawat 30 segundo. */
    public const MESSAGES_LABEL = ['admin' => 'unread or waiting for a reply', 'resident' => 'with new messages'];

    /** Hindi lumalabas ang popup sa camera at scanner pages. */
    private const POPUP_EXCLUDED_ROUTES = ['admin.qr-verification.*', 'admin.iot-dashboard.*', 'admin.iot-scanner.*'];

    public function __construct(private readonly AdminAttention $attention) {}

    /** Nilalagay ang bilang ng badges sa navigation. */
    public function navigation(View $view): void
    {
        $badges = [];
        $user = auth()->user();
        if ($user?->role === UserRole::Admin) {
            $badges = ['admin.reservations.index' => [$this->attention->requestsToReview(), 'waiting for review'],
                'admin.users.index' => [$this->attention->residentsToReview(), 'waiting for review'],
                'admin.messages.index' => [$this->attention->messagesToAnswer(), self::MESSAGES_LABEL[UserRole::Admin->value]]];
        } elseif ($user?->role === UserRole::Resident) {
            $badges = ['resident.messages.index' => [$user->waitingConversations(), self::MESSAGES_LABEL[UserRole::Resident->value]]];
        }
        $view->with('navBadges', array_map(fn (array $badge) => ['count' => $badge[0], 'label' => $badge[0].' '.$badge[1]],
            array_filter($badges, fn (array $badge) => $badge[0] > 0)));
    }

    /**
     * Minamarkahan ng sign-in ang session; ang unang admin page pagkatapos nito ang magdedesisyon: popup kapag may
     * urgent/action items, o wala. Alinman doon, nauubos ang marker kaya hindi na mauulit ang popup sa session na iyon.
     */
    public function popup(View $view): void
    {
        $items = [];
        $request = request();
        if (auth()->user()?->role === UserRole::Admin && $request->hasSession()
            && $request->session()->has(self::POPUP_SESSION_KEY) && ! $request->routeIs(...self::POPUP_EXCLUDED_ROUTES)) {
            $request->session()->forget(self::POPUP_SESSION_KEY);
            $items = array_values(array_filter($this->attention->items(), fn (AttentionItem $item) => $item->severity !== AttentionItem::INFO));
        }
        $view->with('attentionPopupItems', $items);
    }
}
