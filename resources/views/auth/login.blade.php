<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in — NEXORA GLOBAL</title>
    <style>
        body{font-family:system-ui,sans-serif;background:#f3f5f8;color:#182230;min-height:100vh;display:grid;place-items:center;margin:0;padding:20px}
        main{background:white;border:1px solid #e1e6ed;border-radius:12px;padding:28px;width:min(100%,390px);box-sizing:border-box}
        label{display:block;font-weight:600;margin:14px 0 6px}
        input{width:100%;box-sizing:border-box;padding:11px;border:1px solid #cbd3dd;border-radius:7px}
        button{margin-top:18px;width:100%;padding:12px;background:#1d5eaa;color:white;border:0;border-radius:7px;font-weight:600}
        .error{color:#a22;margin:8px 0}.muted{color:#667085;font-size:14px}
    </style>
</head>
<body>
<main>
    <h1>NEXORA GLOBAL</h1>
    <p class="muted">Sign in to your account</p>
    @if (session('status'))
        <p class="muted">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <div class="error" role="alert">{{ $errors->first() }}</div>
    @endif
    <form method="post" action="{{ route('login.store') }}">
        @csrf
        <label for="email">Email address</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" required maxlength="190" autocomplete="username">
        <label for="password">Password</label>
        <input id="password" name="password" type="password" required autocomplete="current-password">
        <label><input type="checkbox" name="remember" value="1" style="width:auto"> Remember me</label>
        <button type="submit">Sign in</button>
    </form>
    <p class="muted">New to NEXORA GLOBAL? <a href="{{ route('register') }}">Create an account</a></p>
</main>
</body>
</html>
