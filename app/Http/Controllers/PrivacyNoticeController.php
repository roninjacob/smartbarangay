<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\IdleSession;
use Illuminate\View\View;

/** Privacy Notice page. */
class PrivacyNoticeController extends Controller
{
    /** Ipinapakita ang Privacy Notice. */
    public function __invoke(IdleSession $idle): View
    {
        return view('privacy', ['isDraft' => (bool) config('accounts.privacy_notice_draft'),
            'unverifiedDays' => User::UNVERIFIED_RETENTION_DAYS, 'idleMinutes' => intdiv($idle->timeout(), 60)]);
    }
}
