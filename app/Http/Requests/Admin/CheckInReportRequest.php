<?php

namespace App\Http\Requests\Admin;

/** Validation ng filters ng check-ins report. */
class CheckInReportRequest extends ReservationReportRequest
{
    protected $redirectRoute = 'admin.reports.checkins';
}
