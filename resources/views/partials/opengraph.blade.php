@php
    $ogHome = config('app.name').' – plan a London route that avoids known ULEZ cameras';
    $ogPageTitle = trim($__env->yieldContent('title'));
    $ogTitle = trim($__env->yieldContent('og_title')) ?: (request()->routeIs('planner') ? $ogHome : ($ogPageTitle ? $ogPageTitle.' – '.config('app.name') : $ogHome));
    $ogDescription = trim($__env->yieldContent('description')) ?: 'Free London route planner. Enter a start and a destination and get a driving route planned around the ULEZ cameras we know of. Not affiliated with TfL.';
    $ogImage = asset('og-image.png');
    $ogImageAlt = 'Avoid ULEZ: a route line bending around a red camera dot, from a green start to a black end.';
    $fbAppId = config('services.facebook.client_id');
@endphp
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ config('app.name') }}">
    <meta property="og:title" content="{{ html_entity_decode($ogTitle, ENT_QUOTES) }}">
    <meta property="og:description" content="{{ html_entity_decode($ogDescription, ENT_QUOTES) }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:locale" content="en_GB">
    <meta property="og:image" content="{{ $ogImage }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:type" content="image/png">
    <meta property="og:image:alt" content="{{ $ogImageAlt }}">
@if ($fbAppId)
    <meta property="fb:app_id" content="{{ $fbAppId }}">
@endif
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ html_entity_decode($ogTitle, ENT_QUOTES) }}">
    <meta name="twitter:description" content="{{ html_entity_decode($ogDescription, ENT_QUOTES) }}">
    <meta name="twitter:image" content="{{ $ogImage }}">
    <meta name="twitter:image:alt" content="{{ $ogImageAlt }}">
