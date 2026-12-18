<?php

namespace App\Http\Requests\Admin;

/** Validation ng filters ng documents report. */
class DocumentReportRequest extends ReservationReportRequest
{
    protected $redirectRoute = 'admin.reports.documents';
}
