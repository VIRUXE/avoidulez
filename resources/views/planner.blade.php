@extends('layouts.app')
@section('container-class', 'app-width-container--wide')

@section('content')
<div id="planner" class="app-planner"
     data-cameras-url="{{ route('api.cameras') }}"
     data-about-url="{{ route('about') }}"
     data-graph-manifest-url="{{ asset('graph/manifest.json') }}"
     data-update-url-template="{{ url('/cameras/__ID__/update') }}">
    <div class="app-planner__panel">
        <h1 class="govuk-heading-l">Plan a route that avoids ULEZ cameras</h1>

        <noscript>
            <div class="govuk-warning-text">
                <span class="govuk-warning-text__icon" aria-hidden="true">!</span>
                <strong class="govuk-warning-text__text">The route planner needs JavaScript turned on.</strong>
            </div>
        </noscript>

        <div id="planner-status" aria-live="polite"></div>

        <form id="planner-form" novalidate autocomplete="off">
            @foreach (['from' => 'From', 'to' => 'To'] as $field => $label)
                <div class="govuk-form-group app-place" data-place="{{ $field }}">
                    <label class="govuk-label govuk-label--s" for="{{ $field }}">{{ $label }}</label>
                    <div class="govuk-hint" id="{{ $field }}-hint">Postcode, street or place in London. Or select this box, then click the map.</div>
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
                        <input class="govuk-checkboxes__input" id="avoid-disabled" name="avoid-disabled" type="checkbox" aria-describedby="avoid-disabled-hint">
                        <label class="govuk-label govuk-checkboxes__label" for="avoid-disabled">Avoid disabled cameras too</label>
                        <div id="avoid-disabled-hint" class="govuk-hint govuk-checkboxes__hint">Cameras reported as destroyed or covered. They may have been repaired since.</div>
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
            <li><span class="app-dot app-dot--avoid"></span> Camera the route avoids</li>
            <li><span class="app-dot app-dot--disabled"></span> Camera reported disabled</li>
        </ul>
    </div>
</div>
@endsection

@push('scripts')
    @vite('resources/js/planner/main.js')
@endpush
