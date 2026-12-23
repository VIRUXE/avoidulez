@extends('layouts.app')
@section('title', 'Do you need to avoid ULEZ?')
@section('robots', 'index,follow')
@section('description', 'Most petrol cars from 2006 and diesel cars from late 2015 meet the ULEZ standard and do not pay. Check whether your vehicle needs to avoid ULEZ at all.')

@php
    $tflChecker = 'https://tfl.gov.uk/modes/driving/check-your-vehicle/';
    $tflDiscounts = 'https://tfl.gov.uk/modes/driving/ultra-low-emission-zone/discounts-and-exemptions';
    $tflLez = 'https://tfl.gov.uk/modes/driving/low-emission-zone';
@endphp

@section('content')
<div class="govuk-grid-row">
    <div class="govuk-grid-column-two-thirds">
        <h1 class="govuk-heading-l">Do you need to avoid ULEZ?</h1>

        <p class="govuk-body-l">Most cars on London’s roads already meet the ULEZ standard. If yours does, you can drive anywhere in the zone without paying, and you do not need this planner.</p>

        <div class="app-eligibility" data-eligibility hidden>
            <form id="eligibility-form" novalidate>
                <div class="govuk-form-group" data-group="vehicle">
                    <fieldset class="govuk-fieldset" aria-describedby="vehicle-error">
                        <legend class="govuk-fieldset__legend govuk-fieldset__legend--s">What do you drive?</legend>
                        <p class="govuk-error-message" id="vehicle-error" hidden></p>
                        <div class="govuk-radios govuk-radios--inline govuk-radios--small" data-module="govuk-radios">
                            @foreach (['car' => 'Car', 'van' => 'Van', 'motorbike' => 'Motorbike'] as $value => $label)
                                <div class="govuk-radios__item">
                                    <input class="govuk-radios__input" id="vehicle-{{ $value }}" name="vehicle" type="radio" value="{{ $value }}">
                                    <label class="govuk-label govuk-radios__label" for="vehicle-{{ $value }}">{{ $label }}</label>
                                </div>
                            @endforeach
                        </div>
                    </fieldset>
                </div>

                <div class="govuk-form-group" data-group="fuel">
                    <fieldset class="govuk-fieldset" aria-describedby="fuel-hint fuel-error">
                        <legend class="govuk-fieldset__legend govuk-fieldset__legend--s">What does it run on?</legend>
                        <div class="govuk-hint" id="fuel-hint">A hybrid counts as the fuel its engine uses.</div>
                        <p class="govuk-error-message" id="fuel-error" hidden></p>
                        <div class="govuk-radios govuk-radios--inline govuk-radios--small" data-module="govuk-radios">
                            @foreach (['petrol' => 'Petrol', 'diesel' => 'Diesel', 'electric' => 'Fully electric'] as $value => $label)
                                <div class="govuk-radios__item">
                                    <input class="govuk-radios__input" id="fuel-{{ $value }}" name="fuel" type="radio" value="{{ $value }}">
                                    <label class="govuk-label govuk-radios__label" for="fuel-{{ $value }}">{{ $label }}</label>
                                </div>
                            @endforeach
                        </div>
                    </fieldset>
                </div>

                <div class="govuk-form-group" data-group="year">
                    <label class="govuk-label govuk-label--s" for="year">Year first registered</label>
                    <div class="govuk-hint" id="year-hint">It is on your V5C logbook, or work it out from the number plate.</div>
                    <p class="govuk-error-message" id="year-error" hidden></p>
                    <input class="govuk-input govuk-input--width-4" id="year" name="year" type="text" inputmode="numeric" maxlength="4" spellcheck="false" aria-describedby="year-hint">
                </div>

                <button type="submit" class="govuk-button" data-module="govuk-button">Check my vehicle</button>
            </form>

            <div id="eligibility-result" aria-live="polite"></div>
        </div>

        <h2 class="govuk-heading-m">Vehicles that meet the standard</h2>
        <p class="govuk-body">Going by the date a vehicle was first registered, these do not pay:</p>
        <table class="govuk-table">
            <thead class="govuk-table__head">
                <tr class="govuk-table__row">
                    <th scope="col" class="govuk-table__header">Vehicle</th>
                    <th scope="col" class="govuk-table__header">First registered</th>
                </tr>
            </thead>
            <tbody class="govuk-table__body">
                <tr class="govuk-table__row"><td class="govuk-table__cell">Fully electric or hydrogen</td><td class="govuk-table__cell">Any year</td></tr>
                <tr class="govuk-table__row"><td class="govuk-table__cell">Petrol car or van, including hybrids</td><td class="govuk-table__cell">From 2006, and many from 2001</td></tr>
                <tr class="govuk-table__row"><td class="govuk-table__cell">Diesel car</td><td class="govuk-table__cell">From September 2015</td></tr>
                <tr class="govuk-table__row"><td class="govuk-table__cell">Diesel van</td><td class="govuk-table__cell">From September 2016</td></tr>
                <tr class="govuk-table__row"><td class="govuk-table__cell">Motorbike</td><td class="govuk-table__cell">From July 2007</td></tr>
            </tbody>
        </table>

        <h2 class="govuk-heading-m">Other vehicles that do not pay</h2>
        <ul class="govuk-list govuk-list--bullet">
            <li>Vehicles in the historic tax class, which most vehicles over 40 years old can join.</li>
            <li>Licensed London taxis.</li>
            <li>Until 24 October 2027, vehicles in the disabled or disabled passenger tax class, and wheelchair accessible vehicles. Some of these must be registered with TfL first.</li>
        </ul>
        <p class="govuk-body">There are more discounts, for example for some people on disability benefits. <a class="govuk-link" href="{{ $tflDiscounts }}" rel="noopener">See all ULEZ discounts and exemptions on the TfL website</a>.</p>

        <h2 class="govuk-heading-m">What about LEZ?</h2>
        <p class="govuk-body">The Low Emission Zone (LEZ) is a separate charge for lorries, buses and coaches, and for older large vans and minibuses. Cars and motorbikes never pay it. <a class="govuk-link" href="{{ $tflLez }}" rel="noopener">See who pays LEZ on the TfL website</a>.</p>
        <p class="govuk-body">The cameras that check for LEZ also check for ULEZ, so the planner avoids them too. If your vehicle meets the ULEZ standard, you can drive past them without paying.</p>

        <h2 class="govuk-heading-m">Check your number plate to be sure</h2>
        <p class="govuk-body">Dates are only a guide: some older vehicles were built to the standard early, and a few newer ones were not. <a class="govuk-link" href="{{ $tflChecker }}" rel="noopener">Check your vehicle by its registration on the TfL website</a>. It is free.</p>

        <p class="govuk-body">If your vehicle does not meet the standard, you can <a class="govuk-link" href="{{ route('planner') }}">plan a route</a> that passes as few known cameras as possible. The charge is still owed: by law, a vehicle that does not meet the ULEZ standard and has no exemption owes the charge for every day it drives in the zone. TfL can only send a penalty when a camera reads the number plate, and there may be cameras we do not know about, including mobile ones.</p>
    </div>
</div>
@endsection

@push('scripts')
    @vite('resources/js/eligibility/eligibility.js')
@endpush
