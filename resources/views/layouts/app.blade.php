<!DOCTYPE html>
<html lang="en" class="govuk-template govuk-template--rebranded">
<head>
    <meta charset="utf-8">
    <title>@hasSection('title')@yield('title') – @endif{{ config('app.name') }}</title>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#1d70b8">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('icons/icon-32.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('icons/icon-180.png') }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="base-url" content="{{ url('/') }}">
    @includeIf('partials.seo')
    @includeIf('partials.opengraph')
    @vite(['resources/css/app.scss', 'resources/js/app.js'])
    @stack('head')
</head>
<body class="govuk-template__body">
    <script>document.body.className += ' js-enabled' + ('noModule' in HTMLScriptElement.prototype ? ' govuk-frontend-supported' : '');</script>
    <a href="#main-content" class="govuk-skip-link" data-module="govuk-skip-link">Skip to main content</a>

    <div class="govuk-generic-header">
        <div class="govuk-generic-header__container govuk-width-container">
            <div class="govuk-generic-header__logo">
                <a href="{{ route('planner') }}" class="govuk-generic-header__homepage-link app-header__name"><img class="app-header__mark" src="{{ asset('icons/icon-192.png') }}" alt="" width="32" height="32">Avoid ULEZ</a>
            </div>
        </div>
    </div>

    <div class="govuk-service-navigation" data-module="govuk-service-navigation">
        <div class="govuk-width-container">
            <div class="govuk-service-navigation__container">
                <nav aria-label="Menu" class="govuk-service-navigation__wrapper">
                    <button type="button" class="govuk-service-navigation__toggle govuk-js-service-navigation-toggle" aria-controls="navigation" hidden aria-hidden="true">Menu</button>
                    <ul class="govuk-service-navigation__list" id="navigation">
                        @php
                            $items = [['planner', 'Plan a route'], ['submissions.create', 'Report a camera'], ['recheck.index', 'Re-check cameras'], ['changes', 'What has changed']];
                            if (auth()->check()) {
                                $items[] = ['submissions.index', 'My submissions'];
                            }
                            $items[] = ['about', 'About'];
                        @endphp
                        @foreach ($items as [$name, $label])
                            <li class="govuk-service-navigation__item @if (request()->routeIs($name)) govuk-service-navigation__item--active @endif">
                                <a class="govuk-service-navigation__link" href="{{ route($name) }}" @if (request()->routeIs($name)) aria-current="page" @endif>{{ $label }}</a>
                            </li>
                        @endforeach
                        @if (auth()->user()?->isAdmin())
                            <li class="govuk-service-navigation__item">
                                <a class="govuk-service-navigation__link" href="{{ url('/admin') }}">Admin</a>
                            </li>
                        @endif
                        @auth
                            <li class="govuk-service-navigation__item app-nav__end">
                                <span class="govuk-service-navigation__text">{{ auth()->user()->name }}</span>
                            </li>
                            <li class="govuk-service-navigation__item">
                                <form method="post" action="{{ route('sign-out') }}">
                                    @csrf
                                    <button type="submit" class="govuk-service-navigation__link app-link-button">Sign out</button>
                                </form>
                            </li>
                        @else
                            <li class="govuk-service-navigation__item app-nav__end @if (request()->routeIs('sign-in')) govuk-service-navigation__item--active @endif">
                                <a class="govuk-service-navigation__link" href="{{ route('sign-in') }}">Sign in</a>
                            </li>
                        @endauth
                    </ul>
                </nav>
            </div>
        </div>
    </div>

    <div class="govuk-width-container @yield('container-class')">
        <main class="govuk-main-wrapper" id="main-content">
            @if (session('success'))
                <div class="govuk-notification-banner govuk-notification-banner--success" role="alert" aria-labelledby="banner-title" data-module="govuk-notification-banner">
                    <div class="govuk-notification-banner__header">
                        <h2 class="govuk-notification-banner__title" id="banner-title">Success</h2>
                    </div>
                    <div class="govuk-notification-banner__content">
                        <p class="govuk-notification-banner__heading">{{ session('success') }}</p>
                    </div>
                </div>
            @endif
            @include('partials.error-summary')
            @yield('content')
        </main>
    </div>

    <footer class="app-footer">
        <div class="govuk-width-container">
            <p class="govuk-body-s"><strong>Not affiliated with TfL or the UK government.</strong> Avoid ULEZ is an independent site.</p>
            <p class="govuk-body-s">
                Camera locations come from members of the public, not from TfL. Map data
                © <a class="govuk-link" href="https://www.openstreetmap.org/copyright" rel="noopener">OpenStreetMap contributors</a>.
            </p>
            <ul class="app-footer__links govuk-body-s">
                <li><a class="govuk-link" href="{{ route('eligibility') }}">Do you need to avoid ULEZ?</a></li>
                <li><a class="govuk-link" href="{{ route('changes') }}">What has changed</a></li>
                <li><a class="govuk-link" href="{{ route('about') }}">About</a></li>
                <li><a class="govuk-link" href="{{ route('privacy') }}">Privacy</a></li>
                <li>This site is open source: <a class="govuk-link" href="{{ config('app.source_url') }}" rel="noopener">code on GitHub</a></li>
            </ul>
        </div>
    </footer>
    @stack('scripts')
</body>
</html>
