<h1>Sign in</h1>
@if (session('error'))<p>{{ session('error') }}</p>@endif
<a href="{{ route('auth.redirect', 'google') }}">Sign in with Google</a>
<a href="{{ route('auth.redirect', 'facebook') }}">Sign in with Facebook</a>
@if ($localSignIn)
    @foreach (['user', 'admin'] as $role)
        <form method="post" action="{{ route('auth.local', $role) }}">@csrf<button>Sign in as test {{ $role }}</button></form>
    @endforeach
@endif
