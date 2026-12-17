<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdatePayFirstRequest;
use App\Models\User;
use App\Services\PayFirst;
use Illuminate\Http\RedirectResponse;

class PayFirstController extends Controller
{
    public function update(UpdatePayFirstRequest $request, User $user, PayFirst $payFirst): RedirectResponse
    {
        $payFirst->change($request->user(), $user->id, $request->boolean('pay_first'), trim((string) $request->validated('pay_first_note')));

        return redirect(route('admin.users.show', $user).'#pay-first')
            ->with('status', $request->boolean('pay_first') ? 'Pay first before printing is on for this resident.' : 'Pay first before printing is off for this resident.');
    }
}
