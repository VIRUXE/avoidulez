@extends('layouts.app')
@section('title', 'Report a camera')

@section('content')
<div class="govuk-grid-row">
    <div class="govuk-grid-column-two-thirds">
        <h1 class="govuk-heading-l">Report a camera</h1>
        <p class="govuk-body">Use this for a camera that is not on the map yet. If it is already there but something has changed, press it on the <a class="govuk-link" href="{{ route('planner') }}">map</a> and choose “Tell us it has changed”.</p>
        @include('submissions._banned')

        <form method="post" action="{{ route('submissions.store') }}" novalidate>
            @csrf
            @include('submissions._fields', ['camera' => null])
            <button type="submit" class="govuk-button" data-module="govuk-button" data-prevent-double-click="true" @disabled(auth()->user()->isBanned())>Send report</button>
        </form>
    </div>
</div>
@endsection

@push('scripts')
    @vite('resources/js/submissions/map-picker.js')
@endpush
