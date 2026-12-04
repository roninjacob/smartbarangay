@extends('layouts.auth')
@section('title', 'Privacy Notice')
@section('shell-class', 'auth-shell-register')
@section('brand-title', 'How SmartBarangay handles your personal information.')
@section('heading', 'Privacy Notice')
@section('subtitle', 'Data Privacy Act of 2012 (Republic Act No. 10173)')

@section('form')
<div class="au-alert au-alert-danger" role="note" data-privacy-draft><span><strong>Draft — for review by Barangay Calayo before final use.</strong></span></div>

<article class="au-form" aria-label="Privacy notice">
    <p>SmartBarangay is the online document request system of Barangay Calayo, Nasugbu, Batangas. This notice explains, in plain language, what personal information the system keeps and why.</p>

    <h2 class="h6 mt-3">What we collect</h2>
    <ul>
        <li>Your name and birthdate</li>
        <li>Your contact number and email address</li>
        <li>Your address in Barangay Calayo</li>
        <li>Requirement files you upload with a request</li>
        <li>Your profile photo, if you add one</li>
    </ul>

    <h2 class="h6 mt-3">Why we collect it</h2>
    <p>To process your barangay document requests and to verify that you are a resident of Barangay Calayo.</p>

    <h2 class="h6 mt-3">Who can see it</h2>
    <p>Only authorized administrators of the Barangay Calayo office. Your uploaded files and certificates are kept in private storage and are not public.</p>

    <h2 class="h6 mt-3">How long we keep it</h2>
    <p>Requests and their history are official records and are kept for barangay record keeping. An account whose email is not verified within {{ \App\Models\User::UNVERIFIED_RETENTION_DAYS }} days is removed.</p>

    <h2 class="h6 mt-3">Questions and your rights</h2>
    <p>You may ask to see or correct your information. For questions about this notice or your data, visit the Barangay Calayo office.</p>
</article>

<p class="au-switch"><a class="au-link" href="{{ route('register') }}">Back to registration</a></p>
@endsection
