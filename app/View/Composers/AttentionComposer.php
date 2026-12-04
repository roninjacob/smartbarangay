<?php

namespace App\View\Composers;

use App\Enums\UserRole;
use App\Services\AdminAttention;
use App\Support\AttentionItem;
use Illuminate\View\View;

/** Admin nav badges and the once-per-session "Needs your attention" popup. Counts come from AdminAttention. */
class AttentionComposer
{
    public const POPUP_SESSION_KEY = 'admin_attention_popup_pending';

    /** The popup never opens over the camera and scanner pages. */
    private const POPUP_EXCLUDED_ROUTES = ['admin.qr-verification.*', 'admin.iot-dashboard.*', 'admin.iot-scanner.*'];

    public function __construct(private readonly AdminAttention $attention) {}

    public function navigation(View $view): void
    {
        $badges = [];
        if (auth()->user()?->role === UserRole::Admin) {
            foreach (['admin.reservations.index' => $this->attention->requestsToReview(), 'admin.users.index' => $this->attention->residentsToReview()] as $route => $count) {
                if ($count > 0) {
                    $badges[$route] = ['count' => $count, 'label' => $count.' waiting for review'];
                }
            }
        }
        $view->with('navBadges', $badges);
    }

    /**
     * Sign-in marks the session; the first eligible admin page after it decides: popup with urgent/action items, or none.
     * Either way the marker is consumed, so the popup (and its counts) never repeat in that session.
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
