@extends('layouts.app')
@section('title', 'About')
@section('robots', 'index,follow')
@section('description', 'How Avoid ULEZ plans London driving routes around known ULEZ cameras, where the camera data comes from, and what the tool cannot tell you.')

@section('content')
<div class="govuk-grid-row">
    <div class="govuk-grid-column-two-thirds">
        <h1 class="govuk-heading-l">About Avoid ULEZ</h1>

        <p class="govuk-body">Avoid ULEZ plans a driving route between two places in Greater London that does not pass any ULEZ camera the site knows about.</p>

        <div class="govuk-warning-text">
            <span class="govuk-warning-text__icon" aria-hidden="true">!</span>
            <strong class="govuk-warning-text__text">
                <span class="govuk-visually-hidden">Warning</span>
                The ULEZ charge is legally due for a non-compliant vehicle driven in the zone whether or not a camera records it.
            </strong>
        </div>

        <h2 class="govuk-heading-m">How it works</h2>
        <p class="govuk-body">Your browser downloads a map of London’s roads and the list of cameras, then works out the route on your own device. The places you search for are sent to a place search service to find them on the map. Your routes are not stored by this site.</p>
        <p class="govuk-body">Roads within 20 metres of a camera are avoided. If there is no way to get there without passing a camera, you get the route that passes the fewest, with each one listed.</p>

        <h2 class="govuk-heading-m">Where the camera data comes from</h2>
        <p class="govuk-body">Camera locations are crowd-sourced. They started from a public community map, and are updated by reports from people who use this site, checked by a moderator before they appear.</p>

        <h2 class="govuk-heading-m">What it cannot tell you</h2>
        <ul class="govuk-list govuk-list--bullet">
            <li>Many reports date from 2023 and 2024. Cameras are added, moved and repaired all the time.</li>
            <li>A route shown with “no known cameras” only means no camera on our list. There may be cameras nobody has reported, including mobile ones.</li>
            <li>Cameras reported as destroyed or covered are still avoided, because many have been repaired since. Tick “Allow routes past cameras reported disabled” to route past them, with a warning.</li>
            <li>Journey times are estimates from speed limits. They do not include traffic.</li>
            <li>Only Greater London is covered.</li>
        </ul>

        <h2 class="govuk-heading-m">Help keep it accurate</h2>
        <p class="govuk-body">If you see a camera that is not on the map, or one that has changed, <a class="govuk-link" href="{{ route('submissions.create') }}">report it</a>.</p>

        <h2 class="govuk-heading-m">Who runs this</h2>
        <p class="govuk-body">Avoid ULEZ is an independent site. It is not affiliated with TfL or the UK government. Road data is © <a class="govuk-link" href="https://www.openstreetmap.org/copyright" rel="noopener">OpenStreetMap contributors</a>.</p>
    </div>
</div>
@endsection
