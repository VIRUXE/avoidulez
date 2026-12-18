@extends('layouts.app')
@section('title', 'You cannot do that')

@section('content')
<h1 class="govuk-heading-l">You cannot do that</h1>
<p class="govuk-body">{{ $exception->getMessage() ?: 'You cannot do that' }}</p>
<p class="govuk-body"><a class="govuk-link" href="{{ route('planner') }}">Plan a route</a></p>
@endsection
