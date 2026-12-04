@php
    $status = $resident->residency_status;
    $review = $resident->residency_revision > 0 ? $resident->residencyReviews()->latest('id')->first() : null;
    $approved = $status === \App\Enums\ResidencyStatus::Approved;
@endphp
<section @class(['residency-banner', 'is-approved' => $approved, 'is-pending' => ! $approved]) aria-labelledby="residency-heading">
    <span class="residency-banner-icon" aria-hidden="true"><x-app-icon :name="$approved ? 'check' : 'users'"/></span>
    <div class="residency-banner-body">
        <h2 id="residency-heading">{{ $status->label() }}</h2>
        <p>{{ match($status) {
            \App\Enums\ResidencyStatus::Approved => 'You can submit new barangay document requests.',
            \App\Enums\ResidencyStatus::Pending => 'Waiting for the barangay office to review your residency. You can update your profile and track your requests.',
            \App\Enums\ResidencyStatus::NeedsCorrection => 'The office asked you to correct your profile. Update it, and it will be reviewed again.',
            \App\Enums\ResidencyStatus::Rejected => 'Your residency was not approved. Contact the Barangay Calayo office if you think this is a mistake.',
        } }}</p>
        @if($review?->to_status === $status && $review?->resident_message)<p class="residency-banner-message"><strong>Message from the barangay office</strong><br>{{ $review->resident_message }}</p>@endif
        @if($resident->residency_reviewed_at)<p class="residency-banner-meta">Last reviewed {{ $resident->residency_reviewed_at->timezone('Asia/Manila')->format('M j, Y g:i A') }}</p>@endif
    </div>
</section>
