<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>NEXORA GLOBAL — Version updates</title>
    <link rel="stylesheet" href="{{ asset('css/admin/version-updates.css') }}">
</head>
<body>
<header>
    <strong>NEXORA GLOBAL / Version updates</strong>
    <span><a href="{{ route('admin.dashboard') }}">Administration</a> · {{ auth()->user()->name }}</span>
</header>
<main>
    <p class="eyebrow">SUPER ADMIN · READ-ONLY DIAGNOSTICS</p>
    <h1>Version updates</h1>
    <p class="muted">Host capability report before enabling package uploads or code activation.</p>

    <section class="summary">
        <div><span>Installed version</span><strong>{{ $version }}</strong></div>
        <div><span>PHP runtime</span><strong>{{ $phpVersion }}</strong></div>
        <div><span>Execution interface</span><strong>{{ $sapi }}</strong></div>
    </section>

    <section class="panel">
        <h2>Upload and execution limits</h2>
        <table>
            <tbody>
                <tr><th>PHP upload_max_filesize</th><td>{{ $uploadLimit['raw'] }}</td></tr>
                <tr><th>PHP post_max_size</th><td>{{ $postLimit['raw'] }}</td></tr>
                <tr><th>memory_limit</th><td>{{ $memoryLimit }}</td></tr>
                <tr><th>max_execution_time</th><td>{{ $maxExecutionTime }} seconds</td></tr>
                <tr><th>max_input_time</th><td>{{ $maxInputTime }} seconds</td></tr>
                <tr><th>Web server / proxy request limit</th><td>Not exposed to PHP — must be confirmed with hosting provider</td></tr>
            </tbody>
        </table>
        <p class="notice">The effective browser upload ceiling is no higher than the smaller of upload_max_filesize and post_max_size, and may be lower because of web-server, proxy, temporary-storage or account-quota limits. This page does not claim that 2,000 MB uploads are available.</p>
    </section>

    <section class="panel">
        <h2>Disk and private storage</h2>
        <table>
            <tbody>
                <tr><th>Free space visible to PHP</th><td>{{ $freeDisk }}</td></tr>
                <tr><th>Total filesystem size visible to PHP</th><td>{{ $totalDisk }}</td></tr>
                <tr><th>Laravel storage directory writable</th><td><span class="{{ $storageWritable ? 'ok' : 'bad' }}">{{ $storageWritable ? 'Yes' : 'No' }}</span></td></tr>
            </tbody>
        </table>
        <p class="muted">Filesystem free space is not necessarily the hosting account's remaining disk quota.</p>
    </section>

    <section class="panel">
        <h2>Required PHP extensions</h2>
        <div class="extension-grid">
            @foreach ($extensions as $name => $loaded)
                <div class="extension"><span>{{ $name }}</span><strong class="{{ $loaded ? 'ok' : 'bad' }}">{{ $loaded ? 'Loaded' : 'Missing' }}</strong></div>
            @endforeach
        </div>
    </section>

    <section class="panel">
        <h2>Updater availability</h2>
        <p><span class="state">Diagnostics only</span></p>
        <p>Package upload, signed-manifest verification, protected-path extraction, backups, staged activation and rollback are not enabled yet. No uploaded archive is executed or installed by this page.</p>
    </section>

    <p><a href="{{ route('admin.dashboard') }}">← Back to administration</a></p>
</main>
</body>
</html>
