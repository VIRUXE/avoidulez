@extends('layouts.app')
@section('title', 'Suggest an update')

@section('content')
<div class="govuk-grid-row">
    <div class="govuk-grid-column-two-thirds">
        <h1 class="govuk-heading-l">Suggest an update</h1>
        @include('submissions._banned')

        <dl class="govuk-summary-list">
            <div class="govuk-summary-list__row">
                <dt class="govuk-summary-list__key">Camera</dt>
                <dd class="govuk-summary-list__value">#{{ $camera->id }}@if ($camera->borough), {{ ucfirst(strtolower($camera->borough)) }}@endif</dd>
            </div>
            <div class="govuk-summary-list__row">
                <dt class="govuk-summary-list__key">Recorded as</dt>
                <dd class="govuk-summary-list__value">{{ $camera->status->label() }}@if ($camera->raw_status) ({{ $camera->raw_status }})@endif</dd>
            </div>
            <div class="govuk-summary-list__row">
                <dt class="govuk-summary-list__key">Last seen</dt>
                <dd class="govuk-summary-list__value">{{ $camera->last_observed_at?->format('j F Y') ?? 'Not known' }}</dd>
            </div>
            <div class="govuk-summary-list__row">
                <dt class="govuk-summary-list__key">Check it</dt>
                <dd class="govuk-summary-list__value"><a class="govuk-link" href="{{ $camera->streetViewUrl() }}" target="_blank" rel="noopener noreferrer">Open in Street View (opens in a new tab)</a></dd>
            </div>
        </dl>

        <p class="govuk-body">Change what is wrong and leave the rest.</p>

        <form method="post" action="{{ route('submissions.update', $camera) }}" novalidate>
            @csrf
            @include('submissions._fields', ['camera' => $camera])
            <button type="submit" class="govuk-button" data-module="govuk-button" data-prevent-double-click="true" @disabled(auth()->user()->isBanned())>Send update</button>
        </form>
    </div>
</div>
@endsection

@push('scripts')
    @vite('resources/js/submissions/map-picker.js')
@endpush
