@extends('layouts.app')
@section('title', 'Privacy')

@section('content')
<div class="govuk-grid-row">
    <div class="govuk-grid-column-two-thirds">
        <h1 class="govuk-heading-l">Privacy</h1>

        <h2 class="govuk-heading-m">If you only plan routes</h2>
        <p class="govuk-body">We store nothing about you. Routes are worked out in your browser and are not sent to us.</p>
        <p class="govuk-body">Places you type are sent to a place search service (Photon, or postcodes.io for postcodes) to find them. Map images come from OpenFreeMap. Those services see your IP address, as any website does.</p>

        <h2 class="govuk-heading-m">If you sign in</h2>
        <p class="govuk-body">You sign in with Google or Facebook. We never see or store a password. We keep:</p>
        <ul class="govuk-list govuk-list--bullet">
            <li>your name</li>
            <li>your email address, if the provider gives us one</li>
            <li>a link to your profile picture</li>
            <li>the camera reports you send, and what was decided about them</li>
        </ul>

        <h2 class="govuk-heading-m">Cookies</h2>
        <p class="govuk-body">This site sets one cookie, which keeps you signed in and protects forms. There are no advertising or tracking cookies.</p>

        <h2 class="govuk-heading-m">Removing your data</h2>
        <p class="govuk-body">To have your account and your reports deleted, or to ask anything about your data, email <a class="govuk-link" href="mailto:{{ config('app.contact_email') }}">{{ config('app.contact_email') }}</a>.</p>
    </div>
</div>
@endsection
