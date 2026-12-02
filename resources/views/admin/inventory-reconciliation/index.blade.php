<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ in_array(substr(app()->getLocale(), 0, 2), ['fa', 'ar', 'he', 'ur'], true) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>NEXORA GLOBAL — {{ __('Inventory reconciliation') }}</title>
    <link rel="stylesheet" href="{{ asset('css/nexora-theme.css') }}">
    <link rel="stylesheet" href="{{ asset('css/nexora-admin.css') }}">
    <style>
        .audit-wrap{max-width:1440px;margin:0 auto;padding:28px 20px}.audit-head{display:flex;justify-content:space-between;align-items:flex-start;gap:20px;flex-wrap:wrap;margin-bottom:24px}.audit-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin:22px 0}.audit-stat,.audit-panel{background:var(--surface, #fff);border:1px solid var(--border, #ddd);border-radius:16px;padding:18px}.audit-stat strong{display:block;font-size:30px;margin-top:8px}.audit-table{width:100%;border-collapse:collapse;min-width:900px}.audit-table th,.audit-table td{padding:13px 12px;border-bottom:1px solid var(--border, #ddd);text-align:start;vertical-align:top}.audit-table th{font-size:12px;color:var(--muted, #777)}.audit-severity{font-weight:700}.audit-severity.critical{color:#c0392b}.audit-severity.high{color:#b7791f}.audit-severity.medium{color:#667085}.audit-muted{color:var(--muted, #777)}@media(max-width:700px){.audit-grid{grid-template-columns:1fr}.audit-wrap{padding:18px 12px}}
    </style>
</head>
<body>
<header style="padding:18px 24px;display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap">
    <strong>NEXORA GLOBAL / {{ __('Inventory control') }}</strong>
    <span><a href="{{ route('admin.dashboard') }}">{{ __('Admin dashboard') }}</a> <button class="theme-toggle" type="button" data-theme-toggle aria-pressed="false"><span data-theme-label>حالت تیره</span></button></span>
</header>
<main class="audit-wrap">
    <div class="audit-head">
        <div><p class="audit-muted">{{ __('Warehouse operations') }} / {{ __('Control report') }}</p><h1>{{ __('Inventory reconciliation') }}</h1><p class="audit-muted">{{ __('Read-only audit of product balances, variants, warehouse reservations and movement ledger.') }}</p></div>
        <a href="{{ route('admin.inventory-reconciliation.index') }}">{{ __('Refresh report') }}</a>
    </div>
    <div class="audit-grid">
        <section class="audit-stat"><span class="audit-muted">{{ __('Tracked products scanned') }}</span><strong>{{ number_format($scannedProducts) }}</strong></section>
        <section class="audit-stat"><span class="audit-muted">{{ __('Warehouse stock rows scanned') }}</span><strong>{{ number_format($scannedStocks) }}</strong></section>
        <section class="audit-stat"><span class="audit-muted">{{ __('Discrepancies found') }}</span><strong>{{ number_format($issues->total()) }}</strong><small class="audit-muted">{{ __('Critical') }}: {{ $criticalCount }} · {{ __('High') }}: {{ $highCount }}</small></section>
    </div>
    <section class="audit-panel">
        <h2>{{ __('Discrepancy register') }}</h2>
        <p class="audit-muted">{{ __('No balances are changed by this report. Review the source documents and post a separately approved adjustment after investigation.') }}</p>
        @if ($issues->isEmpty())
            <p>{{ __('No discrepancies were found in the checks currently enabled.') }}</p>
        @else
            <div style="overflow-x:auto">
                <table class="audit-table">
                    <thead><tr><th>{{ __('Severity') }}</th><th>{{ __('Check') }}</th><th>{{ __('Product / warehouse') }}</th><th>{{ __('Current') }}</th><th>{{ __('Expected / detail') }}</th><th>{{ __('Recommended review') }}</th></tr></thead>
                    <tbody>
                    @foreach ($issues as $issue)
                        <tr>
                            <td><span class="audit-severity {{ $issue['severity'] }}">{{ $issue['severity'] === 'critical' ? __('Critical') : ($issue['severity'] === 'high' ? __('High') : __('Review')) }}</span></td>
                            <td>{{ $issue['title'] }}<small class="audit-muted" style="display:block">{{ $issue['code'] }}</small></td>
                            <td>{{ $issue['subject'] }}</td>
                            <td>{{ is_array($issue['current']) ? json_encode($issue['current'], JSON_UNESCAPED_UNICODE) : $issue['current'] }}</td>
                            <td>{{ is_array($issue['expected']) ? json_encode($issue['expected'], JSON_UNESCAPED_UNICODE) : $issue['expected'] }}</td>
                            <td>{{ $issue['recommendation'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div style="margin-top:18px">{{ $issues->links() }}</div>
        @endif
    </section>
</main>
<script src="{{ asset('js/nexora-theme.js') }}" defer></script>
</body>
</html>
