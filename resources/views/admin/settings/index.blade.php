<!doctype html>
<html lang="{{ str_replace("_", "-", app()->getLocale()) }}" dir="{{ in_array(substr(app()->getLocale(), 0, 2), ["fa", "ar", "he", "ur"], true) ? "rtl" : "ltr" }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __("Platform settings — NEXORA GLOBAL") }}</title>
    <style>
        body{font-family:system-ui,sans-serif;background:#f4f6f9;color:#182230;margin:0}
        header{background:#152238;color:white;padding:18px 5%}
        main{max-width:1100px;margin:28px auto;padding:0 16px}
        section,article{background:white;border:1px solid #e3e8ef;border-radius:10px;padding:18px;margin:16px 0}
        label{display:block;font-weight:600;margin:10px 0 5px}
        input,select,textarea{box-sizing:border-box;width:100%;padding:9px;border:1px solid #cbd5e1;border-radius:6px}
        textarea{min-height:70px;font-family:monospace}
        button{padding:9px 14px;border:0;border-radius:6px;background:#1d5eaa;color:white;cursor:pointer;margin-top:10px}
        .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px}
        .muted{color:#667085;font-size:13px}.status{background:#e8f5ed;padding:12px;border-radius:8px}
        code{overflow-wrap:anywhere}
    </style>
<link rel="stylesheet" href="{{ asset('css/nexora-theme.css') }}"><link rel="stylesheet" href="{{ asset('css/nexora-admin.css') }}"></head>
<body>
<header><strong>NEXORA GLOBAL / {{ __("Platform settings") }}</strong> · <a style="color:white" href="{{ route('admin.dashboard') }}">{{ __('Dashboard') }}</a><button type="button" class="nx-theme-toggle" data-theme-toggle>تغییر پوسته</button></header>
<main>
    <h1>{{ __("Dynamic platform settings") }}</h1>
    <p class="muted">{{ __("Manage database-backed settings without editing PHP files. New settings are private by default; never store passwords, API secrets or payment credentials here.") }}</p>
    @if (session('status'))<p class="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<section role="alert"><strong>{{ __("Please correct the following:") }}</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></section>@endif
    <section>
        <h2>{{ __("Create a setting") }}</h2>
        <form method="post" action="{{ route('admin.settings.store') }}">@csrf
            <div class="grid">
                <div><label for="setting_key">{{ __("Key") }}</label><input id="setting_key" name="setting_key" required maxlength="120" pattern="[a-z][a-z0-9_.-]*" placeholder="storefront.tagline"></div>
                <div><label for="group_name">{{ __("Group") }}</label><input id="group_name" name="group_name" required maxlength="60" value="general"></div>
                <div><label for="value_type">{{ __("Value type") }}</label><select id="value_type" name="value_type"><option value="string">{{ __("Text") }}</option><option value="integer">{{ __("Integer") }}</option><option value="boolean">{{ __("Boolean") }}</option><option value="json">JSON</option></select></div>
            </div>
            <label for="setting_value">{{ __("Value") }}</label><textarea id="setting_value" name="setting_value"></textarea>
            <button type="submit">{{ __("Create setting") }}</button>
        </form>
    </section>
    @forelse ($settings->groupBy('group_name') as $group => $items)
        <h2>{{ ucfirst(str_replace('-', ' ', $group)) }}</h2>
        @foreach ($items as $setting)
            <article>
                <strong><code>{{ $setting->setting_key }}</code></strong>
                <span class="muted"> · {{ $setting->value_type }} · {{ __("private") }}</span>
                <form method="post" action="{{ route('admin.settings.update', $setting) }}">@csrf @method('put')
                    <div class="grid">
                        <div><label>{{ __("Group") }}</label><input name="group_name" value="{{ $setting->group_name }}" required maxlength="60"></div>
                        <div><label>{{ __("Value type") }}</label><select name="value_type">@foreach (['string'=>'Text','integer'=>'Integer','boolean'=>'Boolean','json'=>'JSON'] as $type => $label)<option value="{{ $type }}" @selected($setting->value_type === $type)>{{ __($label) }}</option>@endforeach</select></div>
                    </div>
                    <label>{{ __("Value") }}</label>
                    <textarea name="setting_value">{{ $setting->value_type === 'json' ? json_encode($setting->setting_value['value'] ?? null, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE) : (is_bool($setting->setting_value['value'] ?? null) ? (($setting->setting_value['value'] ?? false) ? 'true' : 'false') : (string) ($setting->setting_value['value'] ?? '')) }}</textarea>
                    <button type="submit">{{ __("Save changes") }}</button>
                </form>
            </article>
        @endforeach
    @empty
        <p class="muted">{{ __("No settings have been created yet.") }}</p>
    @endforelse
</main>
<script src="{{ asset('js/nexora-theme.js') }}" defer></script></body>
</html>
