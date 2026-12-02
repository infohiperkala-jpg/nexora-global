<!doctype html>
<html lang="{{ str_replace("_", "-", app()->getLocale()) }}" dir="{{ in_array(substr(app()->getLocale(), 0, 2), ["fa", "ar", "he", "ur"], true) ? "rtl" : "ltr" }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Sign in') }} — NEXORA GLOBAL</title>
    <link rel="stylesheet" href="{{ asset('css/auth/login.css') }}">
<link rel="stylesheet" href="{{ asset('css/nexora-theme.css') }}"></head>
<body class="auth-page">
<main>
    <h1>NEXORA GLOBAL</h1>
    <p class="muted">{{ __('Sign in to your account') }}</p>
    @if (session('status'))
        <p class="muted">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <div class="error" role="alert">{{ $errors->first() }}</div>
    @endif
    <form method="post" action="{{ route('login.store') }}">
        @csrf
        <label for="email">{{ __('Email address') }}</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" required maxlength="190" autocomplete="username">
        <label for="password">{{ __('Password') }}</label>
        <input id="password" name="password" type="password" required autocomplete="current-password">
        <label><input type="checkbox" name="remember" value="1" style="width:auto"> {{ __('Remember me') }}</label>
        <button type="submit">Sign in</button>
    </form>
    <p class="muted">{{ __('New to NEXORA GLOBAL?') }} <a href="{{ route('register') }}">{{ __('Create an account') }}</a></p>
<button class="theme-toggle auth-theme-toggle" type="button" data-theme-toggle><span data-theme-label>حالت تیره</span></button>
</main>
<script src="{{ asset('js/nexora-theme.js') }}" defer></script></body>
</html>
