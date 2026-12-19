@extends('layouts.app')
@section('title', 'My submissions')

@section('content')
<h1 class="govuk-heading-l">My submissions</h1>
@include('submissions._banned')

@if ($submissions->isEmpty())
    <p class="govuk-body">You have not reported anything yet.</p>
    <a href="{{ route('submissions.create') }}" role="button" draggable="false" class="govuk-button" data-module="govuk-button">Report a camera</a>
@else
    <table class="govuk-table">
        <caption class="govuk-table__caption govuk-visually-hidden">Camera reports you have sent</caption>
        <thead class="govuk-table__head">
            <tr class="govuk-table__row">
                <th scope="col" class="govuk-table__header">Sent</th>
                <th scope="col" class="govuk-table__header">Report</th>
                <th scope="col" class="govuk-table__header">Your note</th>
                <th scope="col" class="govuk-table__header">Outcome</th>
            </tr>
        </thead>
        <tbody class="govuk-table__body">
            @foreach ($submissions as $s)
                <tr class="govuk-table__row">
                    <td class="govuk-table__cell">{{ $s->created_at->format('j M Y') }}</td>
                    <td class="govuk-table__cell">
                        {{ $s->type === 'new' ? 'New camera' : 'Update to camera #'.$s->camera_id }}
                        @if ($s->type === 'update' && $s->proposed === [])
                            <br><span class="app-muted">Seen as recorded</span>
                        @endif
                        @if ($s->observed_at)
                            <br><span class="app-muted">Street View image from {{ $s->observed_at->format('F Y') }}</span>
                        @endif
                        @foreach ($s->proposed as $field => $value)
                            <br><span class="app-muted">{{ $field }}: {{ $value }}</span>
                        @endforeach
                    </td>
                    <td class="govuk-table__cell">{{ $s->note }}</td>
                    <td class="govuk-table__cell">
                        @php($colour = ['pending' => 'govuk-tag--blue', 'approved' => 'govuk-tag--green', 'rejected' => 'govuk-tag--red'][$s->state])
                        <strong class="govuk-tag {{ $colour }}">{{ ['pending' => 'Waiting to be checked', 'approved' => 'Accepted', 'rejected' => 'Not accepted'][$s->state] }}</strong>
                        @if ($s->review_note)
                            <br>{{ $s->review_note }}
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
    {{ $submissions->links('partials.pagination') }}
@endif
@endsection
