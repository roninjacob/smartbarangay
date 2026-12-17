<?php

namespace App\Http\Controllers\Resident;

use App\Http\Controllers\Controller;
use App\Http\Requests\Resident\UpdateEmailPreferencesRequest;
use Illuminate\Http\RedirectResponse;

class EmailPreferencesController extends Controller
{
    public function update(UpdateEmailPreferencesRequest $request): RedirectResponse
    {
        $request->user()->forceFill(['email_reminders' => $request->boolean('email_reminders'),
            'email_office_messages' => $request->boolean('email_office_messages')])->save();

        return redirect()->to(route('resident.profile.edit').'#email-preferences')->with('status', 'Your email preferences have been saved.');
    }
}
