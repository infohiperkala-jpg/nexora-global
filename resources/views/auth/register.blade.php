<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Create account — NEXORA GLOBAL</title><link rel="stylesheet" href="{{ asset('css/auth/register.css') }}"></head><body>
<main class="register-shell"><p class="muted">NEXORA GLOBAL</p><h1>Create your customer account</h1><p class="muted">You can attach identity, business registration or other supporting documents now. You can also add more files later in your customer digital binder.</p>
@if(session('status'))<p class="status">{{ session('status') }}</p>@endif
@if($errors->any())<div class="error"><strong>Please correct the following:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<form method="post" enctype="multipart/form-data" action="{{ route('register.store') }}">@csrf
<div class="register-grid"><label>Full name<input name="name" maxlength="160" value="{{ old('name') }}" autocomplete="name" required></label><label>Email address<input name="email" type="email" maxlength="190" value="{{ old('email') }}" autocomplete="email" required></label></div>
<label>Password<input name="password" type="password" autocomplete="new-password" required minlength="12"><span class="hint">At least 12 characters with uppercase, lowercase and numbers.</span></label>
<label>Confirm password<input name="password_confirmation" type="password" autocomplete="new-password" required></label>
<label>Registration / identity documents (optional)<input name="documents[]" type="file" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.csv,.txt"><span class="hint">Up to 5 files, maximum 20 MB each. Accepted formats: PDF, images, Word, Excel, CSV and TXT.</span></label>
<button type="submit">Create account and save documents</button></form><p class="hint">Already registered? <a href="{{ route('login') }}">Sign in</a></p></main></body></html>