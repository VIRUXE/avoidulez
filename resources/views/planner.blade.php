@extends('layouts.app')
@section('container-class', 'app-width-container--wide')
@section('title', 'ULEZ camera route planner for London')
@section('robots', 'index,follow')
@section('description', 'Free ULEZ camera route planner for London. Enter two places and get a driving route planned around the ULEZ cameras we know of. The charge still applies.')
@section('structured-data')
@php
$graph = [
    '@context' => 'https://schema.org',
    '@graph' => [
        ['@type' => 'WebSite', '@id' => url('/').'#website', 'url' => url('/'), 'name' => config('app.name'), 'inLanguage' => 'en-GB'],
        [
            '@type' => 'WebApplication', '@id' => url('/').'#app', 'name' => config('app.name'), 'url' => url('/'),
            'description' => 'A free route planner that finds driving routes across London that avoid known ULEZ cameras.',
            'applicationCategory' => 'TravelApplication', 'operatingSystem' => 'Any',
            'browserRequirements' => 'Requires JavaScript', 'inLanguage' => 'en-GB',
            'areaServed' => ['@type' => 'City', 'name' => 'London'],
            'isAccessibleForFree' => true,
            'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'GBP'],
            'isPartOf' => ['@id' => url('/').'#website'],
        ],
    ],
];
@endphp
{!! json_encode($graph, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}
@endsection

@section('content')
<div id="planner" class="app-planner"
     data-cameras-url="{{ route('api.cameras') }}"
     data-stats-url="{{ route('api.stats') }}"
     data-about-url="{{ route('about') }}"
     data-report-url="{{ route('submissions.create') }}"
     data-graph-manifest-url="{{ asset('graph/manifest.json') }}"
     data-update-url-template="{{ url('/cameras/__ID__/update') }}">
    <div class="app-planner__panel">
        <h1 class="govuk-heading-l">Plan a route that avoids ULEZ cameras</h1>

        <p class="govuk-body">Most petrol cars from 2006 and diesels from late 2015 do not pay the charge. <a class="govuk-link" href="{{ route('eligibility') }}">Check if you need to avoid ULEZ</a>.</p>

        <ol class="govuk-list govuk-list--number">
            <li>Type where you are starting from and where you are going. A postcode works best. If a list of places appears, choose the right one.</li>
            <li>Press “Plan route”. We look for a way that passes none of the cameras we know about. If there is no such way, we show you the one that passes the fewest.</li>
            <li>Look at the route on the map, and the directions, before you set off. This is not a satnav. It will not talk to you or follow you as you drive.</li>
        </ol>

        <div class="govuk-inset-text">
            <p class="govuk-body"><strong>The charge is still owed.</strong> By law, a vehicle that does not meet the ULEZ standard and has no exemption owes the charge for every day it drives in the zone. TfL can only send a penalty when a camera reads the number plate, and there may be cameras we do not know about, including mobile ones. <a class="govuk-link" href="https://tfl.gov.uk/modes/driving/check-your-vehicle/" rel="noopener">Check your number plate on the TfL website</a>.</p>
            <p class="govuk-body">We can only avoid cameras we know about, and there may be others. <a class="govuk-link" href="{{ route('changes') }}">See what has changed on the map</a> or <a class="govuk-link" href="{{ route('submissions.create') }}">tell us about a camera</a>.</p>
        </div>

        <noscript>
            <div class="govuk-warning-text">
                <span class="govuk-warning-text__icon" aria-hidden="true">!</span>
                <strong class="govuk-warning-text__text">The route planner cannot work because JavaScript is turned off in your browser. Turn it on in your browser’s settings, or try another device.</strong>
            </div>
        </noscript>

        <div id="planner-status" aria-live="polite"></div>

        <form id="planner-form" novalidate autocomplete="off">
            @foreach (['from' => 'From', 'to' => 'To'] as $field => $label)
                <div class="govuk-form-group app-place" data-place="{{ $field }}">
                    <label class="govuk-label govuk-label--s" for="{{ $field }}">{{ $label }}</label>
                    <div class="govuk-hint" id="{{ $field }}-hint">A postcode, street or place. You can also press this box, then press the spot on the map.</div>
                    <p class="govuk-error-message" id="{{ $field }}-error" hidden></p>
                    <input class="govuk-input" id="{{ $field }}" name="{{ $field }}" type="text" spellcheck="false"
                           aria-describedby="{{ $field }}-hint" role="combobox" aria-expanded="false" aria-autocomplete="list"
                           aria-controls="{{ $field }}-suggestions">
                    <ul class="app-suggestions" id="{{ $field }}-suggestions" role="listbox" hidden></ul>
                    @if ($field === 'from')
                        <button type="button" class="govuk-button govuk-button--secondary app-button--small" id="use-location" data-module="govuk-button">Use my location</button>
                    @endif
                </div>
            @endforeach

            <div class="govuk-form-group">
                <div class="govuk-checkboxes govuk-checkboxes--small" data-module="govuk-checkboxes">
                    <div class="govuk-checkboxes__item">
                        <input class="govuk-checkboxes__input" id="allow-disabled" name="allow-disabled" type="checkbox" aria-describedby="allow-disabled-hint">
                        <label class="govuk-label govuk-checkboxes__label" for="allow-disabled">Allow routes past broken or covered cameras</label>
                        <div id="allow-disabled-hint" class="govuk-hint govuk-checkboxes__hint">Leave this unticked if you are not sure. These cameras were broken or covered when last reported, but many have been repaired since.</div>
                    </div>
                </div>
            </div>

            <button type="submit" class="govuk-button" id="plan-route" data-module="govuk-button" disabled aria-disabled="true">Plan route</button>
        </form>

        <div id="planner-result" aria-live="polite"></div>

        <p class="govuk-body-s app-muted" id="planner-data-date"></p>
    </div>

    <div class="app-planner__map">
        <div id="map" class="app-map" role="application" aria-label="Map of London showing known ULEZ cameras"></div>
        <ul class="app-legend govuk-body-s">
            <li><span class="app-dot app-dot--avoid"></span> Camera we plan around</li>
            <li><span class="app-dot app-dot--disabled"></span> Camera last reported broken or covered</li>
            <li><span class="app-swatch app-swatch--zone"></span> Edge of Greater London. We only plan roads inside it</li>
            <li><span class="app-swatch app-swatch--approach"></span> The part outside London, which you plan yourself. E is where it meets our route</li>
        </ul>
    </div>
</div>
@endsection

@push('scripts')
    @vite('resources/js/planner/main.js')
@endpush
