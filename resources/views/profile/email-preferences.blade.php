{{-- Aling optional emails ang gusto ng resident. Laging pinapadala ang essential (ResidentEmails). --}}
<x-ui.card class="pf-section is-email-preferences" id="email-preferences" icon="mail" title="Email preferences" heading-id="email-preferences-heading" subtitle="Every update also stays in your notifications.">
    <form method="POST" action="{{ route('resident.profile.email-preferences.update') }}">
        @csrf @method('PUT')
        <p class="pf-hint"><strong>Always sent:</strong> residency decisions, ready for pickup, pickup receipts, rejected, cancelled or closed requests, changes to your booked day, and account security emails.</p>
        <div class="form-check form-switch pf-switch">
            <input class="form-check-input" type="checkbox" role="switch" id="email_reminders" name="email_reminders" value="1" @checked($user->email_reminders)>
            <label class="form-check-label" for="email_reminders"><b>Appointment reminders</b><small>One day before your pickup appointment.</small></label>
        </div>
        <div class="form-check form-switch pf-switch">
            <input class="form-check-input" type="checkbox" role="switch" id="email_office_messages" name="email_office_messages" value="1" @checked($user->email_office_messages)>
            <label class="form-check-label" for="email_office_messages"><b>Messages from the office</b><small>When the barangay office writes to you, at most once every 15 minutes per conversation.</small></label>
        </div>
        <div class="pf-actions"><button type="submit" class="btn btn-primary" data-saving-label="Saving…"><x-app-icon name="check"/>Save email preferences</button></div>
    </form>
</x-ui.card>
