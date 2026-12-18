{{-- Privacy Notice page (public). --}}
@extends('layouts.auth')
@section('title', 'Privacy Notice')
@section('shell-class', 'auth-shell-register')
@section('brand-title', 'How SmartBarangay handles your personal information.')
@section('heading', 'Privacy Notice')
@section('subtitle', 'Data Privacy Act of 2012 (Republic Act No. 10173)')

@section('form')
@if($isDraft)
<div class="au-alert au-alert-danger" role="note" data-privacy-draft><span><strong>Draft — for review by Barangay Calayo before final use.</strong></span></div>
@endif

<article class="au-form" aria-label="Privacy notice">
    <p>SmartBarangay is the online document request system of Barangay Calayo, Nasugbu, Batangas. This notice explains, in plain language, what personal information the system keeps and why.</p>

    <h2 class="h6 mt-3">What we collect</h2>
    <ul>
        <li><strong>Who you are:</strong> your name and birthdate, and your civil status, occupation and emergency contact if you add them</li>
        <li><strong>How to reach you:</strong> your contact number, email address, and address or sitio in Barangay Calayo</li>
        <li><strong>Files:</strong> requirement files uploaded with a request, and your profile photo if you add one</li>
        <li><strong>Your requests:</strong> the details you give, appointments, status changes, QR tickets, certificates, check-ins and on-site payments</li>
        <li><strong>Messages:</strong> what you and the office write to each other about a request or your residency review, with the sender and time</li>
        <li><strong>Security records:</strong> the internet (IP) address and browser used to sign in, sign out or change a password, including failed attempts</li>
    </ul>
    <p>We do not ask for a valid ID when you register. Your password is stored only in scrambled form that nobody can read.</p>

    <h2 class="h6 mt-3">Why we collect it</h2>
    <p>To process your barangay document requests, to verify that you are a resident of Barangay Calayo, to prepare your certificate, to tell you about your request, and to protect accounts from misuse.</p>

    <h2 class="h6 mt-3">Who can see it</h2>
    <p>You can see your own information. Authorized administrators of the Barangay Calayo office can see it to do their work. Your QR ticket holds only a random code, not your personal details. The system does not sell your information or use it for advertising.</p>

    <h2 class="h6 mt-3">Where it is kept</h2>
    <p>In the system's database and private file storage on its web hosting server. Uploaded files, photos and certificates have no public link. Email is used only for the messages listed below.</p>

    <h2 class="h6 mt-3">Messages with the office</h2>
    <p>Messages are stored as an official record. They cannot be edited or deleted, by you or by the office. Only you and authorized Barangay Calayo administrators can read them. The activity log records that a message was sent, not what it says.</p>

    <h2 class="h6 mt-3">Emails we send</h2>
    <ul>
        <li><strong>Always sent:</strong> email verification and password reset, residency decisions, account deactivated or active again, document ready for pickup, pickup receipt, a request that was rejected, cancelled or closed by the office, and a change to your appointment.</li>
        <li><strong>Optional:</strong> appointment reminders and notices that the office sent you a message. You can turn these off in your profile, under Email preferences.</li>
    </ul>

    <h2 class="h6 mt-3">How long we keep it</h2>
    <ul>
        <li><strong>Unverified accounts:</strong> an account whose email is not verified within {{ $unverifiedDays }} days is deleted automatically, with its profile photo, if it has no requests or office records.</li>
        <li><strong>Temporary data:</strong> expired password-reset links, certificate previews and QR scanner security codes are cleaned up automatically.</li>
        <li><strong>Requests:</strong> requests with their files, payments, check-ins and certificates are official records. They are kept for barangay record keeping and are not deleted automatically.</li>
        <li><strong>Messages:</strong> messages with the office are kept for as long as the request or resident record they belong to. They are not deleted automatically.</li>
        <li><strong>Activity log:</strong> records of sign-ins and office actions are also kept and cannot be edited or deleted in the system.</li>
        <li><strong>Backups:</strong> a backup made by the office can still hold older data until that backup is replaced.</li>
    </ul>
    <p>For your safety, you are signed out after {{ $idleMinutes }} {{ $idleMinutes === 1 ? 'minute' : 'minutes' }} without activity.</p>

    <h2 class="h6 mt-3">Your rights</h2>
    <p>You may ask for a copy of your information, ask us to correct it, object to how it is used, or ask for it to be deleted. You can correct many details yourself in your profile. Deletion requests are handled by the office; official records may have to be kept. You may also file a complaint with the National Privacy Commission.</p>

    <h2 class="h6 mt-3">Contact</h2>
    <p>For questions about this notice or your data, visit the Barangay Calayo office in Nasugbu, Batangas.</p>
</article>

<p class="au-switch"><a class="au-link" href="{{ route('register') }}">Back to registration</a></p>
@endsection
