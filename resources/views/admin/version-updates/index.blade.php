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


    <section class="panel upload-panel"
        data-chunk-bytes="{{ $releaseUploadChunkBytes }}"
        data-max-bytes="{{ $releaseUploadMaxBytes }}"
        data-start-url="{{ route('admin.version-updates.uploads.start') }}"
        data-status-url="{{ route('admin.version-updates.uploads.status', ['upload' => '__UPLOAD__']) }}"
        data-chunk-url="{{ route('admin.version-updates.uploads.chunks.store', ['upload' => '__UPLOAD__', 'index' => '__INDEX__']) }}"
        data-complete-url="{{ route('admin.version-updates.uploads.complete', ['upload' => '__UPLOAD__']) }}"
        data-abort-url="{{ route('admin.version-updates.uploads.abort', ['upload' => '__UPLOAD__']) }}">
        <h2>Private resumable package upload</h2>
        <p class="muted">Each chunk is sent separately and stored outside the public web root. Select the same file and provide the same SHA-256 after reconnecting to resume an interrupted session.</p>
        <div class="upload-warning">
            Configured chunk size: {{ number_format($releaseUploadChunkBytes / 1024, 0) }} KiB · Maximum declared package size: {{ number_format($releaseUploadMaxBytes / (1024 ** 3), 2) }} GiB.
            These are application limits, not confirmation of the host's HTTP limits or disk quota.
        </div>
        <p><strong>Release trust key:</strong> <span class="{{ $releaseTrustKeyConfigured ? 'ok' : 'bad' }}">{{ $releaseTrustKeyConfigured ? 'Configured' : 'Not configured — verification will fail closed' }}</span></p>
        <label for="release-file">Release ZIP</label>
        <input id="release-file" type="file" accept=".zip,application/zip">
        <label for="release-sha256">Expected SHA-256 of the complete ZIP</label>
        <input id="release-sha256" type="text" inputmode="text" autocomplete="off" placeholder="64 lowercase hexadecimal characters">
        <div class="upload-actions">
            <button type="button" id="release-upload-start" {{ $releaseTrustKeyConfigured && $extensions['zip'] ? '' : 'disabled' }}>Upload / resume</button>
            <button type="button" id="release-upload-abort" disabled>Abort session</button>
        </div>
        <progress id="release-upload-progress" max="100" value="0"></progress>
        <p id="release-upload-status" class="muted" role="status" aria-live="polite">No package selected.</p>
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
