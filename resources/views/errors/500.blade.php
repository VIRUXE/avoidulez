@extends('layouts.app')
@section('title', 'Sorry, there is a problem with the site')

@section('content')
<h1 class="govuk-heading-l">Sorry, there is a problem with the site</h1>
<p class="govuk-body">Try again later.</p>
<p class="govuk-body"><a class="govuk-link" href="{{ route('planner') }}">Plan a route</a></p>
@endsection
