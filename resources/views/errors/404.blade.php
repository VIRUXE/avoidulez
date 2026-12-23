@extends('layouts.app')
@section('title', 'Page not found')

@section('content')
<h1 class="govuk-heading-l">Page not found</h1>
<p class="govuk-body">We could not find that page. If you typed the address, check it for mistakes.</p>
<p class="govuk-body"><a class="govuk-link" href="{{ route('planner') }}">Plan a route</a></p>
@endsection
