@extends('layouts.app')
@section('title', 'Too many requests')

@section('content')
<h1 class="govuk-heading-l">Too many requests</h1>
<p class="govuk-body">{{ $exception->getMessage() ?: 'You have done that too many times in a row. Wait a minute, then try again.' }}</p>
<p class="govuk-body"><a class="govuk-link" href="{{ route('planner') }}">Plan a route</a></p>
@endsection
