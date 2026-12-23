@extends('layouts.app')
@section('title', 'Sign in')

@section('content')
<div class="govuk-grid-row">
    <div class="govuk-grid-column-two-thirds">
        <h1 class="govuk-heading-l">Sign in</h1>
        <p class="govuk-body">You do not need to sign in to plan a route. You only sign in to tell us about a camera.</p>

        @if ($providers)
            <p class="govuk-body">Use the Google or Facebook account you already have. You type your password on their website, and we never see it.</p>
        @endif

        @forelse ($providers as $provider => $label)
            <p><a href="{{ route('auth.redirect', $provider) }}" role="button" draggable="false" class="govuk-button govuk-button--secondary" data-module="govuk-button">Sign in with {{ $label }}</a></p>
        @empty
            <div class="govuk-inset-text">Signing in is not available yet. You can still plan a route.</div>
        @endforelse

        @if ($providers)
            <p class="govuk-body-s">We store your name, email address and profile picture link. <a class="govuk-link" href="{{ route('privacy') }}">Read what we keep and why</a>.</p>
        @endif

        @if ($localSignIn)
            <div class="govuk-inset-text">
                <p class="govuk-body"><strong>Development only.</strong> These buttons do not exist on the live site.</p>
                @foreach (['user', 'admin'] as $role)
                    <form method="post" action="{{ route('auth.local', $role) }}" class="app-inline-form">
                        @csrf
                        <button type="submit" class="govuk-button govuk-button--warning" data-module="govuk-button">Sign in as test {{ $role }}</button>
                    </form>
                @endforeach
            </div>
        @endif
    </div>
</div>
@endsection
