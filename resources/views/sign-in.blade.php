@extends('layouts.app')
@section('title', 'Sign in')

@section('content')
<div class="govuk-grid-row">
    <div class="govuk-grid-column-two-thirds">
        <h1 class="govuk-heading-l">Sign in</h1>
        <p class="govuk-body">You only need to sign in to report a camera. Planning a route needs no account.</p>

        <p><a href="{{ route('auth.redirect', 'google') }}" role="button" draggable="false" class="govuk-button govuk-button--secondary" data-module="govuk-button">Sign in with Google</a></p>
        <p><a href="{{ route('auth.redirect', 'facebook') }}" role="button" draggable="false" class="govuk-button govuk-button--secondary" data-module="govuk-button">Sign in with Facebook</a></p>

        <p class="govuk-body-s">We store your name, email address and profile picture link. See <a class="govuk-link" href="{{ route('privacy') }}">privacy</a>.</p>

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
