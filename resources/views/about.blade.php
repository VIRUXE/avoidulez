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

        <h2 class="govuk-heading-m">What it is for</h2>
        <p class="govuk-body">Avoid ULEZ is for planning journeys inside Greater London, which is where the ULEZ applies. It works best for local trips that you can check against the map. It is not a satnav: it does not give turn-by-turn guidance, so a long journey needs someone to watch the road.</p>

        <h2 class="govuk-heading-m">How it works</h2>
        <p class="govuk-body">Your browser downloads a map of London’s roads and the list of cameras, then works out the route on your own device. The places you search for are sent to a place search service to find them on the map. Your routes are not stored by this site.</p>
        <p class="govuk-body">Roads within 20 metres of a camera are avoided. If there is no way to get there without passing a camera, you get the route that passes the fewest, with each one listed.</p>

        <h2 class="govuk-heading-m">Starting or finishing outside London</h2>
        <p class="govuk-body">You can start or finish outside Greater London. We cannot plan roads outside it, so we pick the road where your route joins or leaves London. That choice avoids known cameras first, then favours the nearest road. It is marked E on the map, and a dashed line shows where you go from or to it. Getting there is up to you.</p>

        <h2 class="govuk-heading-m">Where the camera data comes from</h2>
        <p class="govuk-body">Camera locations are crowd-sourced. They started from three public community maps: London ULEZ (juliemaps.co.uk, last updated in May 2024), Bromley and Croydon, and Havering, Barking and Dagenham. The last two are still kept up to date by volunteers. The maps include the London Low Emission Zone cameras that share the same poles. Updates come from people who use this site, checked by a moderator before they appear.</p>
        <p class="govuk-body">There is no official list of camera locations, so our total will not match official figures. Some cameras on our list are reported as covered or damaged, and some real cameras are missing.</p>

        <h2 class="govuk-heading-m">What it cannot tell you</h2>
        <ul class="govuk-list govuk-list--bullet">
            <li>Many reports date from 2023 and 2024. Cameras are added, moved and repaired all the time.</li>
            <li>A route shown with “no known cameras” only means no camera on our list. There may be cameras nobody has reported, including mobile ones.</li>
            <li>Cameras reported as destroyed or covered are still avoided, because many have been repaired since. Tick “Allow routes past cameras reported disabled” to route past them, with a warning.</li>
            <li>Journey times are estimates from speed limits. They do not include traffic.</li>
            <li>Routing stops at the Greater London boundary. For a place outside it we choose the road in, but do not plan the drive to it. The boundary is approximate, so a camera right on it may be missed.</li>
        </ul>

        <h2 class="govuk-heading-m">Help keep it accurate</h2>
        <p class="govuk-body">If you see a camera that is not on the map, or one that has changed, <a class="govuk-link" href="{{ route('submissions.create') }}">report it</a>.</p>

        <h2 class="govuk-heading-m">Who runs this</h2>
        <p class="govuk-body">Avoid ULEZ is an independent site. It is not affiliated with TfL or the UK government. Road data is © <a class="govuk-link" href="https://www.openstreetmap.org/copyright" rel="noopener">OpenStreetMap contributors</a>.</p>
    </div>
</div>
@endsection
