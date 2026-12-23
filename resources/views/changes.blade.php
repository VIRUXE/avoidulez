@extends('layouts.app')
@section('title', 'What has changed on the map')
@section('robots', 'index,follow')
@section('description', 'See which ULEZ cameras were added to the Avoid ULEZ map, taken off it or changed, with the newest changes first.')

@section('content')
<div class="govuk-grid-row">
    <div class="govuk-grid-column-two-thirds">
        <h1 class="govuk-heading-l">What has changed on the map</h1>
        <p class="govuk-body">Cameras we have added, taken off or changed. The newest changes are at the top.</p>
        @if ($since)
            <p class="govuk-body">This list starts on {{ \Illuminate\Support\Carbon::parse($since)->format('j F Y') }}.</p>
        @endif

        <details class="govuk-details">
            <summary class="govuk-details__summary"><span class="govuk-details__summary-text">What the words mean</span></summary>
            <div class="govuk-details__text">
                <ul class="govuk-list govuk-list--bullet">
                    <li><strong>In place</strong>: the camera is there. We cannot tell if it is switched on.</li>
                    <li><strong>Not confirmed</strong>: it is on our list, but we do not know what state it is in.</li>
                    <li><strong>Covered up</strong>: it is there, but was painted or covered when last reported.</li>
                    <li><strong>Broken or missing</strong>: it was damaged, cut down or gone when last reported. It may have been repaired since.</li>
                    <li><strong>Taken off the map</strong>: there is no camera there any more.</li>
                </ul>
            </div>
        </details>

        <h2 class="govuk-heading-s">Choose what to see</h2>
        <ul class="govuk-list">
            @foreach ($filters as $key => $filter)
                <li>
                    @if ($key === $show)
                        <strong aria-current="true">{{ $filter['label'] }} ({{ number_format($filter['count']) }})</strong>
                    @else
                        <a class="govuk-link" href="{{ route('changes', $key === 'all' ? [] : ['show' => $key]) }}">{{ $filter['label'] }} ({{ number_format($filter['count']) }})</a>
                    @endif
                </li>
            @endforeach
        </ul>

        @forelse ($changes->groupBy(fn ($change) => $change->created_at?->format('j F Y') ?? 'Date not known') as $day => $onDay)
            <h2 class="govuk-heading-m">{{ $day }}</h2>
            <dl class="govuk-summary-list">
                @foreach ($onDay as $change)
                    <div class="govuk-summary-list__row">
                        <dt class="govuk-summary-list__key">Camera {{ $change->camera_id }}@if ($change->camera?->borough)<br><span class="govuk-!-font-weight-regular">{{ ucwords(strtolower($change->camera->borough)) }}</span>@endif</dt>
                        <dd class="govuk-summary-list__value">{{ $change->publicSummary() }}</dd>
                        @if ($change->camera)
                            <dd class="govuk-summary-list__actions">
                                <a class="govuk-link" href="{{ $change->camera->streetViewUrl() }}" target="_blank" rel="noopener noreferrer">See the street<span class="govuk-visually-hidden"> at camera {{ $change->camera_id }} on Google (opens in a new tab)</span></a>
                            </dd>
                        @endif
                    </div>
                @endforeach
            </dl>
        @empty
            <p class="govuk-body">Nothing to show here yet.</p>
        @endforelse

        {{ $changes->links('partials.pagination') }}

        <p class="govuk-body">Something wrong or missing? <a class="govuk-link" href="{{ route('submissions.create') }}">Tell us about a camera</a>.</p>
    </div>
</div>
@endsection
