@extends('layouts.app')
@section('title', 'Your page expired')

@section('content')
<h1 class="govuk-heading-l">Your page expired</h1>
<p class="govuk-body">Go back, refresh the page and try again.</p>
<p class="govuk-body"><a class="govuk-link" href="{{ route('planner') }}">Plan a route</a></p>
@endsection
