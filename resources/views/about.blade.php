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
                The charge is still owed. By law, a vehicle that does not meet the ULEZ standard and has no exemption owes the charge for every day it drives in the zone. TfL can only send a penalty when a camera reads the number plate, and there may be cameras we do not know about, including mobile ones.
            </strong>
        </div>

        <h2 class="govuk-heading-m">What it is for</h2>
        <p class="govuk-body">Avoid ULEZ is for planning journeys inside Greater London, which is where the ULEZ applies. It works best for local trips that you can check against the map. It is not a satnav. It will not talk to you or follow you as you drive, so look at the whole route before you set off.</p>

        <h2 class="govuk-heading-m">How it works</h2>
        <p class="govuk-body">Your phone or computer works out the route itself, so we never see or keep it. The places you type are sent to a place search service, only to find them on the map.</p>
        <p class="govuk-body">Roads within 20 metres of a camera are avoided. If every way there passes a camera, you get the route that passes the fewest, with a list of them.</p>

        <h2 class="govuk-heading-m">Starting or finishing outside London</h2>
        <p class="govuk-body">You can start or finish outside Greater London. We cannot plan roads outside it, so we pick the road where your route joins or leaves London. That choice avoids known cameras first, then favours the nearest road. It is marked E on the map, and a dashed line shows where you go from or to it. Getting there is up to you.</p>

        <h2 class="govuk-heading-m">Where the camera data comes from</h2>
        <p class="govuk-body">Our camera list is crowd-sourced, which means it comes from members of the public. It started from three public community maps: London ULEZ (juliemaps.co.uk, last updated in May 2024), Bromley and Croydon, and Havering, Barking and Dagenham. The last two are still kept up to date by volunteers. The maps include the London Low Emission Zone cameras that share the same poles. People who use this site also send us updates, and a person checks each one before it goes on the map.</p>
        <p class="govuk-body">In December 2026 we started comparing our list with newer Google Street View pictures. Where a picture clearly shows a camera in place, we have corrected the map. A picture cannot show whether a camera is working. You can <a class="govuk-link" href="{{ route('changes') }}">see every change since then</a>.</p>
        <p class="govuk-body">There is no official list of camera locations, so our total will not match official figures. Some cameras on our list are covered or broken, and some real cameras are not on it.</p>

        <h2 class="govuk-heading-m">What it cannot tell you</h2>
        <ul class="govuk-list govuk-list--bullet">
            <li>Most reports date from 2023 and 2024, and we have not been able to confirm every camera since. Cameras are added, moved and repaired all the time.</li>
            <li>A route shown with “no known cameras” only means no camera on our list. There may be cameras nobody has reported, including mobile ones.</li>
            <li>We still avoid cameras that were broken or covered when last reported, because many have been repaired since. If you tick “Allow routes past broken or covered cameras”, your route may pass them, and we warn you when it does.</li>
            <li>Journey times are estimates from speed limits. They do not include traffic.</li>
            <li>We only plan roads inside Greater London. If you start or finish outside it, you plan that part yourself. We may miss a camera right on the edge of London.</li>
        </ul>

        <h2 class="govuk-heading-m">What it costs</h2>
        <p class="govuk-body">The charge is £12.50 a day for a car, van or motorcycle that does not meet the ULEZ standards. If it is not paid by midnight on the third day after you drive in the zone, TfL sends a penalty charge notice for £180, reduced to £90 if you pay within 14 days. See <a class="govuk-link" href="https://tfl.gov.uk/modes/driving/ultra-low-emission-zone/penalty-charges-for-ulez" rel="noopener">TfL’s penalty charges page</a>.</p>

        <h2 class="govuk-heading-m">Does the ULEZ cut pollution?</h2>
        <p class="govuk-body">London’s air has got much cleaner since 2017. How much of that is down to the ULEZ depends on who you ask and how they measure it.</p>
        <ul class="govuk-list govuk-list--bullet">
            <li>A <a class="govuk-link" href="https://doi.org/10.1038/s44407-025-00030-9" rel="noopener">University of Birmingham study (2025)</a> found the first central London zone cut nitrogen dioxide (NO<sub>2</sub>) by about 20% at roadside monitors in 2019. It found no measurable effect from the 2023 expansion to all of London, possibly because many people had already replaced their cars before it started.</li>
            <li>An <a class="govuk-link" href="https://doi.org/10.1088/1748-9326/ac30c1" rel="noopener">Imperial College study (2021)</a> found the 2019 zone cut NO<sub>2</sub> by under 3% on average, against a longer-term fall that was already happening.</li>
            <li>The <a class="govuk-link" href="https://www.london.gov.uk/programmes-strategies/environment-and-climate-change/environment-and-climate-change-publications/london-wide-ultra-low-emission-zone-one-year-report" rel="noopener">Mayor and TfL’s own report (2025)</a> estimates roadside NO<sub>2</sub> in outer London was 4.8% lower after a year than it would have been without the expansion. It was reviewed by independent experts, but written by the bodies that run the scheme.</li>
        </ul>
        <p class="govuk-body">The pollution readings come from the <a class="govuk-link" href="https://www.londonair.org.uk/LondonAir/General/about.aspx" rel="noopener">London Air Quality Network</a>, set up in 1993 and now run by Imperial College London. Its monitors are owned by local councils, TfL, Defra and business groups, and anyone can download the data. Recent readings can change for up to a year while they are checked.</p>

        <h2 class="govuk-heading-m">Help keep it accurate</h2>
        <p class="govuk-body">If you see a camera that is not on the map, <a class="govuk-link" href="{{ route('submissions.create') }}">tell us about it</a>. If one on the map has changed, press it on the <a class="govuk-link" href="{{ route('planner') }}">map</a> and choose “Tell us it has changed”. You need to sign in first.</p>

        <h2 class="govuk-heading-m">Who runs this</h2>
        <p class="govuk-body">Avoid ULEZ is an independent site. It is not affiliated with TfL or the UK government. Road data is © <a class="govuk-link" href="https://www.openstreetmap.org/copyright" rel="noopener">OpenStreetMap contributors</a>.</p>
    </div>
</div>
@endsection
