<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>NEXORA GLOBAL — Version updates</title>
    <link rel="stylesheet" href="{{ asset('css/admin/version-updates.css') }}">
</head>
<body>
<header>
    <strong>NEXORA GLOBAL / Version updates</strong>
    <span><a href="{{ route('admin.dashboard') }}">Administration</a> · {{ auth()->user()->name }}</span>
</header>
<main>
    <p class="eyebrow">SUPER ADMIN · HOST DIAGNOSTICS + PRIVATE RELEASE INTAKE</p>
    <h1>Version updates</h1>
    <p class="muted">Host limits and secure release-package intake. Code activation remains disabled.</p>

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
        data-extract-url="{{ route('admin.version-updates.uploads.extract', ['upload' => '__UPLOAD__']) }}"
        data-preview-url="{{ route('admin.version-updates.uploads.preview', ['upload' => '__UPLOAD__']) }}"
        data-plan-url="{{ route('admin.version-updates.uploads.plans.store', ['upload' => '__UPLOAD__']) }}"
        data-revalidate-plan-url="{{ route('admin.version-updates.plans.revalidate', ['plan' => '__PLAN__']) }}"
        data-backup-plan-url="{{ route('admin.version-updates.plans.backup', ['plan' => '__PLAN__']) }}"
        data-database-backup-plan-url="{{ route('admin.version-updates.plans.database-backup', ['plan' => '__PLAN__']) }}"
        data-file-backup-download-url="{{ route('admin.version-updates.plans.file-backup.download', ['plan' => '__PLAN__']) }}"
        data-database-backup-download-url="{{ route('admin.version-updates.plans.database-backup.download', ['plan' => '__PLAN__']) }}"
        data-verify-backup-pair-url="{{ route('admin.version-updates.plans.verify-backup-pair', ['plan' => '__PLAN__']) }}"
        data-abort-url="{{ route('admin.version-updates.uploads.abort', ['upload' => '__UPLOAD__']) }}">
        <h2>Private resumable package upload</h2>
        <p class="muted">Each chunk is sent separately and stored outside the public web root. Select the same file and provide the same SHA-256 after reconnecting to resume an interrupted session. Verified packages can be expanded into a separate private staging directory; this does not change live application files.</p>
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
            <button type="button" id="release-extract" disabled>Extract to private staging</button>
            <button type="button" id="release-preview" disabled>Preview live-file changes</button>
            <button type="button" id="release-plan" disabled>Create preflight plan</button>
            <button type="button" id="release-backup" disabled>Create verified private file backup</button>
            <button type="button" id="release-database-backup" disabled>Create verified MySQL database backup</button>
            <button type="button" id="release-file-backup-download" disabled>Download verified file backup</button>
            <button type="button" id="release-database-backup-download" disabled>Download verified database backup</button>
            <button type="button" id="release-verify-backup-pair" disabled>Verify backup pair</button>
        </div>
        <progress id="release-upload-progress" max="100" value="0"></progress>
        <p id="release-upload-status" class="muted" role="status" aria-live="polite">No package selected.</p>
        <div id="release-change-preview" class="release-preview" aria-live="polite"></div>
        <p id="release-plan-status" class="muted" role="status" aria-live="polite">No preflight plan created.</p>
    </section>

    <section class="panel">
        <h2>Updater availability</h2>
        <p><span class="state">Private intake + isolated extraction + read-only change preview</span></p>
        <p>Resumable chunk upload, signed archive verification, isolated private extraction and a paginated read-only comparison against live application files are available to Super Admins. The preview classifies manifest files as new, replace or unchanged, validates the staged tree, and shows SHA-256 values without writing to live paths. The preflight can create checksum-verified private file and MySQL database snapshots. Database export requires MySQL with InnoDB tables and stops if views, triggers, routines or events exist. Neither backup changes live files. User uploads and external provider state are not included; restoration, replacement, deletion, migrations, activation and rollback remain disabled.</p>
    </section>

    <p><a href="{{ route('admin.dashboard') }}">← Back to administration</a></p>
</main>

<script>
(() => {
    const panel = document.querySelector('.upload-panel');
    if (!panel) return;
    const fileInput = document.getElementById('release-file');
    const hashInput = document.getElementById('release-sha256');
    const startButton = document.getElementById('release-upload-start');
    const abortButton = document.getElementById('release-upload-abort');
    const extractButton = document.getElementById('release-extract');
    const previewButton = document.getElementById('release-preview');
    const previewContainer = document.getElementById('release-change-preview');
    const planButton = document.getElementById('release-plan');
    const backupButton = document.getElementById('release-backup');
    const databaseBackupButton = document.getElementById('release-database-backup');
    const fileBackupDownloadButton = document.getElementById('release-file-backup-download');
    const databaseBackupDownloadButton = document.getElementById('release-database-backup-download');
    const verifyBackupPairButton = document.getElementById('release-verify-backup-pair');
    const planStatus = document.getElementById('release-plan-status');
    const progress = document.getElementById('release-upload-progress');
    const status = document.getElementById('release-upload-status');
    const chunkBytes = Number(panel.dataset.chunkBytes);
    const maxBytes = Number(panel.dataset.maxBytes);
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    let activeUpload = null;
    let activePlanId = localStorage.getItem('nexora-release-active-plan');
    let busy = false;
    let lastVerifiedUpload = localStorage.getItem('nexora-release-verified-upload');
    const savedFileBackup = localStorage.getItem('nexora-release-file-backup-ready') === '1';
    const savedDatabaseBackup = localStorage.getItem('nexora-release-database-backup-ready') === '1';
    if (lastVerifiedUpload) { extractButton.disabled = false; previewButton.disabled = false; planButton.disabled = false; }
    if (activePlanId) {
        backupButton.disabled = savedFileBackup;
        databaseBackupButton.disabled = !savedFileBackup;
        fileBackupDownloadButton.disabled = !savedFileBackup;
        databaseBackupDownloadButton.disabled = !(savedFileBackup && savedDatabaseBackup);
        verifyBackupPairButton.disabled = !(savedFileBackup && savedDatabaseBackup);
    }

    const url = (template, upload, index) => template.replace('__UPLOAD__', encodeURIComponent(upload)).replace('__PLAN__', encodeURIComponent(upload)).replace('__INDEX__', String(index));
    const setStatus = (message) => { status.textContent = message; };
    const digest = async (buffer) => {
        const hash = await crypto.subtle.digest('SHA-256', buffer);
        return Array.from(new Uint8Array(hash), byte => byte.toString(16).padStart(2, '0')).join('');
    };
    const request = async (target, options = {}) => {
        const response = await fetch(target, { credentials: 'same-origin', ...options, headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', ...(options.headers || {}) } });
        const body = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(body.message || ('Request failed (' + response.status + ')'));
        return body;
    };
    const keyFor = (file, sha) => 'nexora-release-upload:' + [file.name, file.size, file.lastModified, sha].join(':');

    startButton.addEventListener('click', async () => {
        if (busy) return;
        const file = fileInput.files?.[0];
        const expectedHash = hashInput.value.trim().toLowerCase();
        if (!file || !/^[a-f0-9]{64}$/.test(expectedHash)) {
            setStatus('Choose a ZIP file and enter its 64-character SHA-256 digest.');
            return;
        }
        if (!file.name.toLowerCase().endsWith('.zip') || file.size < 1 || file.size > maxBytes) {
            setStatus('The selected file is not a ZIP or exceeds the configured application size limit.');
            return;
        }
        if (!window.crypto?.subtle) {
            setStatus('Secure browser cryptography is unavailable. Use HTTPS and a supported browser.');
            return;
        }
        busy = true;
        startButton.disabled = true;
        abortButton.disabled = true;
        progress.value = 0;
        try {
            const storageKey = keyFor(file, expectedHash);
            let session = null;
            const saved = localStorage.getItem(storageKey);
            if (saved) {
                try {
                    const candidate = JSON.parse(saved);
                    session = await request(url(panel.dataset.statusUrl, candidate.upload_id));
                    activeUpload = candidate.upload_id;
                    if (session.status === 'verified') {
                        localStorage.removeItem(storageKey);
                        activeUpload = null;
                        lastVerifiedUpload = candidate.upload_id;
                        localStorage.setItem('nexora-release-verified-upload', lastVerifiedUpload);
                        extractButton.disabled = false;
                        previewButton.disabled = false;
                        planButton.disabled = false;
                        setStatus('This package was already verified and is stored privately. Version: ' + (session.version || 'unknown') + '.');
                        return;
                    }
                    if (session.status === 'assembling') {
                        setStatus('The server is already assembling and verifying this package. Refresh this page shortly to check its result.');
                        return;
                    }
                    if (session.status === 'rejected') {
                        localStorage.removeItem(storageKey);
                        activeUpload = null;
                        setStatus('The previous package verification was rejected. Check the SHA-256 and release signature before starting a new session.');
                        return;
                    }
                    if (session.status !== 'uploading') throw new Error('The saved upload session is no longer active.');
                } catch (_) {
                    localStorage.removeItem(storageKey);
                    session = null;
                }
            }
            if (!session) {
                const chunkCount = Math.ceil(file.size / chunkBytes);
                session = await request(panel.dataset.startUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ original_name: file.name, total_bytes: file.size, chunk_bytes: chunkBytes, chunk_count: chunkCount, sha256: expectedHash })
                });
                activeUpload = session.upload_id;
                localStorage.setItem(storageKey, JSON.stringify({ upload_id: activeUpload }));
                session = await request(url(panel.dataset.statusUrl, activeUpload));
            }
            abortButton.disabled = false;
            const received = new Set(session.received_indices || []);
            for (let index = 0; index < session.chunk_count; index++) {
                if (received.has(index)) {
                    progress.value = Math.round(((index + 1) / session.chunk_count) * 100);
                    continue;
                }
                const part = file.slice(index * chunkBytes, Math.min(file.size, (index + 1) * chunkBytes));
                const buffer = await part.arrayBuffer();
                const chunkHash = await digest(buffer);
                const form = new FormData();
                form.append('chunk', new Blob([buffer]), 'chunk-' + index + '.part');
                form.append('sha256', chunkHash);
                await request(url(panel.dataset.chunkUrl, activeUpload, index), { method: 'POST', body: form });
                progress.value = Math.round(((index + 1) / session.chunk_count) * 100);
                setStatus('Uploaded chunk ' + (index + 1) + ' of ' + session.chunk_count + '.');
            }
            setStatus('All chunks received. Verifying archive signature and file inventory…');
            const completed = await request(url(panel.dataset.completeUrl, activeUpload), { method: 'POST' });
            localStorage.removeItem(storageKey);
            activeUpload = null;
            abortButton.disabled = true;
            lastVerifiedUpload = completed.upload_id;
            localStorage.setItem('nexora-release-verified-upload', lastVerifiedUpload);
            extractButton.disabled = false;
            previewButton.disabled = false;
            planButton.disabled = false;
            setStatus('Package signature verified and stored privately. Version: ' + (completed.version || 'unknown') + '. You may now extract it to isolated private staging.');
        } catch (error) {
            setStatus(error.message + ' Select the same file and SHA-256 later to resume.');
        } finally {
            busy = false;
            startButton.disabled = false;
        }
    });


    extractButton.addEventListener('click', async () => {
        if (!lastVerifiedUpload || busy) return;
        busy = true;
        extractButton.disabled = true;
        try {
            const result = await request(url(panel.dataset.extractUrl, lastVerifiedUpload), { method: 'POST' });
            setStatus('Verified release expanded into private staging: ' + result.extraction_path + '. The live application has not been changed or activated.');
            previewButton.disabled = false;
        } catch (error) {
            setStatus(error.message);
        } finally {
            busy = false;
            extractButton.disabled = false;
        }
    });


    let previewPage = 1;
    const renderPreview = (data) => {
        previewContainer.replaceChildren();
        const heading = document.createElement('h3');
        heading.textContent = 'Read-only change preview · ' + data.version + ' (' + data.release_id + ')';
        const note = document.createElement('p');
        note.className = 'muted';
        note.textContent = 'Snapshot generated ' + data.generated_at + '. No files were changed. This preview does not reserve or lock live files.';
        const summary = document.createElement('p');
        summary.textContent = 'Files: ' + data.summary.files + ' · New: ' + data.summary.add + ' · Replace: ' + data.summary.replace + ' · Unchanged: ' + data.summary.unchanged + ' · Explicit deletions: ' + data.summary.delete + ' · Already absent: ' + data.summary.delete_missing;
        const table = document.createElement('table');
        const head = document.createElement('thead');
        const headerRow = document.createElement('tr');
        ['Action', 'Path', 'Current SHA-256', 'Release SHA-256'].forEach(label => {
            const cell = document.createElement('th'); cell.textContent = label; headerRow.appendChild(cell);
        });
        head.appendChild(headerRow); table.appendChild(head);
        const body = document.createElement('tbody');
        data.changes.forEach(change => {
            const row = document.createElement('tr');
            [change.action, change.path, change.current_sha256 || '—', change.release_sha256].forEach(value => {
                const cell = document.createElement('td'); cell.textContent = String(value); row.appendChild(cell);
            });
            body.appendChild(row);
        });
        table.appendChild(body);
        const pager = document.createElement('div');
        pager.className = 'upload-actions';
        const previous = document.createElement('button');
        previous.type = 'button'; previous.textContent = 'Previous'; previous.disabled = data.pagination.page <= 1;
        previous.addEventListener('click', () => loadPreview(data.pagination.page - 1));
        const pageLabel = document.createElement('span');
        pageLabel.textContent = 'Page ' + data.pagination.page + ' of ' + data.pagination.last_page + ' (' + data.pagination.total + ' files)';
        const next = document.createElement('button');
        next.type = 'button'; next.textContent = 'Next'; next.disabled = data.pagination.page >= data.pagination.last_page;
        next.addEventListener('click', () => loadPreview(data.pagination.page + 1));
        pager.append(previous, pageLabel, next);
        const warning = document.createElement('p');
        warning.className = 'notice';
        warning.textContent = 'Important: this is a point-in-time comparison only. Only deletions explicitly listed in the signed manifest are shown; none are performed. No file is copied or replaced, and no activation or rollback is available.';
        previewContainer.append(heading, note, summary, table, pager, warning);
    };
    const loadPreview = async (page = 1) => {
        if (!lastVerifiedUpload || busy) return;
        busy = true; previewButton.disabled = true;
        try {
            const target = url(panel.dataset.previewUrl, lastVerifiedUpload) + '?page=' + page;
            const data = await request(target, { method: 'POST' });
            previewPage = data.pagination.page;
            renderPreview(data);
            setStatus('Read-only preview ready. No live application files were changed.');
        } catch (error) {
            setStatus(error.message);
            previewContainer.replaceChildren();
        } finally {
            busy = false; previewButton.disabled = false;
        }
    };
    previewButton.addEventListener('click', () => loadPreview(1));

    planButton.addEventListener('click', async () => {
        if (!lastVerifiedUpload || busy) return;
        busy = true;
        planButton.disabled = true;
        planStatus.textContent = 'Creating a signed, read-only preflight snapshot…';
        try {
            const created = await request(url(panel.dataset.planUrl, lastVerifiedUpload), { method: 'POST' });
            planStatus.textContent = 'Plan ' + created.plan_id + ' prepared. Rechecking the live-file snapshot…';
            const checked = await request(url(panel.dataset.revalidatePlanUrl, created.plan_id), { method: 'POST' });
            planStatus.textContent = 'Plan ' + checked.plan_id + ' · ' + checked.status.toUpperCase() +
                ' · release ' + checked.version + ' · expires ' + checked.expires_at +
                (checked.validated_at ? ' · checked ' + checked.validated_at : '') +
                '. This is a read-only preflight; it does not back up, replace, delete, migrate or activate files.';
            if (checked.status === 'ready') {
                activePlanId = checked.plan_id;
                localStorage.setItem('nexora-release-active-plan', activePlanId);
                localStorage.removeItem('nexora-release-file-backup-ready');
                localStorage.removeItem('nexora-release-database-backup-ready');
                backupButton.disabled = false;
                databaseBackupButton.disabled = true;
                fileBackupDownloadButton.disabled = true;
                databaseBackupDownloadButton.disabled = true;
            } else {
                activePlanId = null;
                backupButton.disabled = true;
                databaseBackupButton.disabled = true;
                fileBackupDownloadButton.disabled = true;
                databaseBackupDownloadButton.disabled = true;
                planStatus.textContent += ' Create a new plan after reviewing the live changes.';
            }
        } catch (error) {
            planStatus.textContent = error.message + ' No live application files were changed.';
        } finally {
            busy = false;
            planButton.disabled = false;
        }
    });




    backupButton.addEventListener('click', async () => {
        if (!activePlanId || busy) return;
        busy = true;
        backupButton.disabled = true;
        planStatus.textContent = 'Creating a private backup of files that would be replaced or deleted, then verifying every archived SHA-256…';
        try {
            const result = await request(url(panel.dataset.backupPlanUrl, activePlanId), { method: 'POST' });
            planStatus.textContent = 'Backup ' + result.backup_id + ' · ' + result.status.toUpperCase() +
                ' · ' + result.file_count + ' files · ' + result.archive_bytes + ' bytes · SHA-256 ' + result.archive_sha256 +
                '. Live files changed: no. Database included: no. Activation and rollback are still disabled.';
            localStorage.setItem('nexora-release-file-backup-ready', '1');
            databaseBackupButton.disabled = false;
            fileBackupDownloadButton.disabled = false;
        } catch (error) {
            planStatus.textContent = error.message + ' No live application files were changed.';
            backupButton.disabled = false;
        } finally {
            busy = false;
        }
    });


    databaseBackupButton.addEventListener('click', async () => {
        if (!activePlanId || busy) return;
        busy = true;
        databaseBackupButton.disabled = true;
        planStatus.textContent = 'Exporting a consistent MySQL snapshot into private gzip storage and verifying the compressed archive…';
        try {
            const result = await request(url(panel.dataset.databaseBackupPlanUrl, activePlanId), { method: 'POST' });
            planStatus.textContent = 'Database backup ' + result.backup_id + ' · ' + result.status.toUpperCase() +
                ' · ' + result.table_count + ' tables · ' + result.row_count + ' rows · ' + result.archive_bytes +
                ' compressed bytes · SHA-256 ' + result.archive_sha256 +
                '. Database included: yes. Live files changed: no. User-uploaded files and external provider state are not included; restore and activation remain disabled.';
            localStorage.setItem('nexora-release-database-backup-ready', '1');
            databaseBackupDownloadButton.disabled = false;
            verifyBackupPairButton.disabled = false;
        } catch (error) {
            planStatus.textContent = error.message + ' No live application files were changed.';
            databaseBackupButton.disabled = false;
        } finally {
            busy = false;
        }
    });

    fileBackupDownloadButton.addEventListener('click', () => {
        if (!activePlanId) return;
        window.location.assign(url(panel.dataset.fileBackupDownloadUrl, activePlanId));
    });

    verifyBackupPairButton.addEventListener('click', async () => {
        if (!activePlanId || busy) return;
        busy = true;
        verifyBackupPairButton.disabled = true;
        planStatus.textContent = 'Re-reading both private archives and verifying their manifests and SHA-256 digests…';
        try {
            const result = await request(url(panel.dataset.verifyBackupPairUrl, activePlanId), { method: 'POST' });
            planStatus.textContent = 'Backup pair VERIFIED · ' + result.verification_id +
                ' · file SHA-256 ' + result.file_archive_sha256 +
                ' · database SHA-256 ' + result.database_archive_sha256 +
                ' · verified ' + result.verified_at +
                '. Live files changed: no. Database restored: no.';
        } catch (error) {
            planStatus.textContent = error.message + ' No live files or database contents were changed.';
            verifyBackupPairButton.disabled = false;
        } finally {
            busy = false;
        }
    });

    databaseBackupDownloadButton.addEventListener('click', () => {
        if (!activePlanId) return;
        window.location.assign(url(panel.dataset.databaseBackupDownloadUrl, activePlanId));
    });

    abortButton.addEventListener('click', async () => {
        if (!activeUpload || busy) return;
        busy = true;
        abortButton.disabled = true;
        try {
            await request(url(panel.dataset.abortUrl, activeUpload), { method: 'DELETE' });
            for (let i = 0; i < localStorage.length; i++) {
                const key = localStorage.key(i);
                if (key?.startsWith('nexora-release-upload:')) {
                    const value = JSON.parse(localStorage.getItem(key) || '{}');
                    if (value.upload_id === activeUpload) localStorage.removeItem(key);
                }
            }
            activeUpload = null;
            setStatus('Upload session aborted and private chunks deleted.');
            progress.value = 0;
        } catch (error) {
            setStatus(error.message);
        } finally {
            busy = false;
        }
    });
})();
</script>

</body>
</html>
