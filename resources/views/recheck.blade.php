@extends('layouts.app')
@section('title', 'Re-check cameras')

@section('content')
<div class="govuk-grid-row">
    <div class="govuk-grid-column-two-thirds">
        <h1 class="govuk-heading-l">Re-check cameras</h1>
        @include('submissions._banned')

        <p class="govuk-body">
            Most cameras here were last seen in 2023 or 2024.
            @if ($near)
                These are the {{ $cameras->count() }} nearest to you.
            @else
                The ones with a newer Street View picture come first, then the ones seen longest ago.
            @endif
            Look at each one, on the street or in Street View, and say what you find. Every report is checked before the map changes.
        </p>
        <p class="govuk-body">If you use Street View, enter the image date it shows, so an old picture does not count as seen today. Leave the date empty if you saw the camera yourself today.</p>

        <form method="post" action="{{ route('recheck.near') }}" data-recheck-near hidden>
            @csrf
            <input type="hidden" name="lat">
            <input type="hidden" name="lng">
            <button type="submit" class="govuk-button govuk-button--secondary" data-module="govuk-button">Show cameras near me</button>
            @if ($near)
                <a class="govuk-link govuk-!-margin-left-3" href="{{ route('recheck.index') }}">Show the oldest first</a>
            @endif
            <p class="govuk-error-message" data-recheck-near-error hidden></p>
        </form>

        @forelse ($cameras as $camera)
            @php($failed = $errors->any() && (int) old('camera') === $camera->id)
            <div class="govuk-summary-card app-recheck" data-recheck-card>
                <div class="govuk-summary-card__title-wrapper">
                    <h2 class="govuk-summary-card__title">Camera #{{ $camera->id }}@if ($camera->borough), {{ ucfirst(strtolower($camera->borough)) }}@endif</h2>
                    <ul class="govuk-summary-card__actions">
                        <li class="govuk-summary-card__action">
                            <a class="govuk-link" href="{{ $camera->streetViewUrl() }}" target="_blank" rel="noopener noreferrer">Open in Street View<span class="govuk-visually-hidden"> (camera #{{ $camera->id }}, opens in a new tab)</span></a>
                        </li>
                    </ul>
                </div>
                <div class="govuk-summary-card__content">
                    <dl class="govuk-summary-list">
                        <div class="govuk-summary-list__row">
                            <dt class="govuk-summary-list__key">Recorded as</dt>
                            <dd class="govuk-summary-list__value">{{ $camera->status->label() }}@if ($camera->raw_status) ({{ $camera->raw_status }})@endif</dd>
                        </div>
                        <div class="govuk-summary-list__row">
                            <dt class="govuk-summary-list__key">Last seen</dt>
                            <dd class="govuk-summary-list__value">{{ $camera->last_observed_at?->format('j F Y') ?? 'Not known' }}</dd>
                        </div>
                        @if ($camera->streetViewCheck?->checked_at)
                            <div class="govuk-summary-list__row">
                                <dt class="govuk-summary-list__key">Street View check</dt>
                                <dd class="govuk-summary-list__value">{{ $camera->streetViewCheck->resultLabel() }}, checked {{ $camera->streetViewCheck->checked_at->format('j F Y') }}</dd>
                            </div>
                        @endif
                    </dl>

                    <form method="post" action="{{ route('recheck.store', $camera) }}" data-recheck-form novalidate>
                        @csrf
                        <input type="hidden" name="camera" value="{{ $camera->id }}">
                        <div class="govuk-form-group @if ($failed) govuk-form-group--error @endif">
                            <fieldset class="govuk-fieldset" role="group" aria-describedby="seen-hint-{{ $camera->id }}">
                                <legend class="govuk-fieldset__legend govuk-fieldset__legend--s">Street View image date (optional)</legend>
                                <div id="seen-hint-{{ $camera->id }}" class="govuk-hint">For example, 5 2025</div>
                                <p class="govuk-error-message" data-recheck-error @if (! $failed) hidden @endif><span class="govuk-visually-hidden">Error:</span> <span data-recheck-error-text>{{ $failed ? $errors->first() : '' }}</span></p>
                                <div class="govuk-date-input">
                                    <div class="govuk-date-input__item">
                                        <div class="govuk-form-group">
                                            <label class="govuk-label govuk-date-input__label" for="{{ $failed ? 'seen' : 'seen-month-'.$camera->id }}">Month</label>
                                            <input class="govuk-input govuk-date-input__input govuk-input--width-2" id="{{ $failed ? 'seen' : 'seen-month-'.$camera->id }}" name="seen_month" type="text" inputmode="numeric" value="{{ $failed ? old('seen_month') : '' }}">
                                        </div>
                                    </div>
                                    <div class="govuk-date-input__item">
                                        <div class="govuk-form-group">
                                            <label class="govuk-label govuk-date-input__label" for="seen-year-{{ $camera->id }}">Year</label>
                                            <input class="govuk-input govuk-date-input__input govuk-input--width-4" id="seen-year-{{ $camera->id }}" name="seen_year" type="text" inputmode="numeric" value="{{ $failed ? old('seen_year') : '' }}">
                                        </div>
                                    </div>
                                </div>
                            </fieldset>
                        </div>
                        <div class="govuk-button-group app-recheck__buttons">
                            @foreach (\App\Http\Controllers\RecheckController::STATES as $value => $label)
                                <button type="submit" name="state" value="{{ $value }}" class="govuk-button govuk-button--secondary" data-module="govuk-button" @disabled(auth()->user()->isBanned())>{{ $label }}</button>
                            @endforeach
                        </div>
                    </form>
                    <p class="govuk-body app-recheck__done" data-recheck-done hidden></p>
                </div>
            </div>
        @empty
            <p class="govuk-body">There is nothing left for you to check. Thank you.</p>
        @endforelse

        @unless ($near)
            {{ $cameras->links('partials.pagination') }}
        @endunless
    </div>
</div>
@endsection

@push('scripts')
    @vite('resources/js/recheck/recheck.js')
@endpush
