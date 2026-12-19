<meta name="description" content="@yield('description', 'A free ULEZ camera route planner for London. Enter a start and a destination and get a driving route planned around the ULEZ cameras we know of.')">
<meta name="robots" content="@yield('robots', 'noindex,nofollow')">
<link rel="canonical" href="{{ url()->current() }}">
@hasSection('structured-data')
<script type="application/ld+json">@yield('structured-data')</script>
@endif
