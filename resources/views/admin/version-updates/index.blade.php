<!doctype html>
<html lang="{{ str_replace("_", "-", app()->getLocale()) }}" dir="{{ in_array(substr(app()->getLocale(), 0, 2), ["fa", "ar", "he", "ur"], true) ? "rtl" : "ltr" }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>NEXORA GLOBAL — به‌روزرسانی نسخه</title>
    <link rel="stylesheet" href="{{ asset('css/admin/version-updates.css') }}">
<link rel="stylesheet" href="{{ asset('css/nexora-theme.css') }}"><link rel="stylesheet" href="{{ asset('css/nexora-admin.css') }}"></head>
<body>
<header>
    <strong>NEXORA GLOBAL / به‌روزرسانی نسخه</strong>
    <span><a href="{{ route('admin.dashboard') }}">مدیریت</a> · {{ auth()->user()->name }}</span>
<button type="button" class="nx-theme-toggle" data-theme-toggle>تغییر پوسته</button></header>
<main>
    <p class="eyebrow">مدیر ارشد · عیب‌یابی میزبان و دریافت خصوصی بسته انتشار</p>
    <h1>به‌روزرسانی نسخه</h1>
    <p class="muted">محدودیت‌های میزبان و دریافت امن بسته انتشار. فعال‌سازی کد غیرفعال است.</p>

    <section class="summary">
        <div><span>نسخه نصب‌شده</span><strong>{{ $version }}</strong></div>
        <div><span>نسخه PHP</span><strong>{{ $phpVersion }}</strong></div>
        <div><span>رابط اجرا</span><strong>{{ $sapi }}</strong></div>
    </section>

    <section class="panel">
        <h2>محدودیت‌های بارگذاری و اجرا</h2>
        <table>
            <tbody>
                <tr><th>حداکثر اندازه فایل بارگذاری PHP</th><td>{{ $uploadLimit['raw'] }}</td></tr>
                <tr><th>حداکثر اندازه درخواست POST در PHP</th><td>{{ $postLimit['raw'] }}</td></tr>
                <tr><th>محدودیت حافظه</th><td>{{ $memoryLimit }}</td></tr>
                <tr><th>حداکثر زمان اجرا</th><td>{{ $maxExecutionTime }} ثانیه</td></tr>
                <tr><th>حداکثر زمان پردازش ورودی</th><td>{{ $maxInputTime }} ثانیه</td></tr>
                <tr><th>محدودیت درخواست وب‌سرور / پراکسی</th><td>از طریق PHP قابل مشاهده نیست — باید از شرکت میزبانی تأیید شود</td></tr>
            </tbody>
        </table>
        <p class="notice">حداکثر واقعی بارگذاری مرورگر از مقدار کوچک‌تر upload_max_filesize و post_max_size بیشتر نیست و ممکن است به‌دلیل محدودیت وب‌سرور، پراکسی، فضای موقت یا سهمیه حساب کمتر باشد. این صفحه ادعا نمی‌کند بارگذاری ۲۰۰۰ مگابایتی در دسترس است.</p>
    </section>

    <section class="panel">
        <h2>فضای دیسک و ذخیره‌سازی خصوصی</h2>
        <table>
            <tbody>
                <tr><th>فضای آزاد قابل مشاهده برای PHP</th><td>{{ $freeDisk }}</td></tr>
                <tr><th>کل فضای فایل‌سیستم قابل مشاهده برای PHP</th><td>{{ $totalDisk }}</td></tr>
                <tr><th>امکان نوشتن در پوشه ذخیره‌سازی لاراول</th><td><span class="{{ $storageWritable ? 'ok' : 'bad' }}">{{ $storageWritable ? 'بله' : 'خیر' }}</span></td></tr>
            </tbody>
        </table>
        <p class="muted">فضای آزاد فایل‌سیستم لزوماً معادل سهمیه باقی‌مانده حساب میزبانی نیست.</p>
    </section>

    <section class="panel">
        <h2>افزونه‌های موردنیاز PHP</h2>
        <div class="extension-grid">
            @foreach ($extensions as $name => $loaded)
                <div class="extension"><span>{{ $name }}</span><strong class="{{ $loaded ? 'ok' : 'bad' }}">{{ $loaded ? 'بارگذاری‌شده' : 'موجود نیست' }}</strong></div>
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
        <h2>بارگذاری خصوصی و قابل ادامه بسته</h2>
        <p class="muted">هر بخش فایل جداگانه ارسال و خارج از مسیر عمومی وب ذخیره می‌شود. برای ادامه بارگذاری قطع‌شده، پس از اتصال مجدد همان فایل و مقدار SHA-256 قبلی را انتخاب کنید. بسته‌های تأییدشده در پوشه موقت خصوصی جداگانه استخراج می‌شوند و فایل‌های زنده برنامه را تغییر نمی‌دهند.</p>
        <div class="upload-warning">
            اندازه تنظیم‌شده هر بخش: {{ number_format($releaseUploadChunkBytes / 1024, 0) }} کیبی‌بایت · حداکثر اندازه تعریف‌شده بسته: {{ number_format($releaseUploadMaxBytes / (1024 ** 3), 2) }} گیبی‌بایت.
            این موارد محدودیت‌های برنامه هستند و تأییدکننده محدودیت HTTP یا سهمیه دیسک میزبان نیستند.
        </div>
        <p><strong>کلید اعتماد انتشار:</strong> <span class="{{ $releaseTrustKeyConfigured ? 'ok' : 'bad' }}">{{ $releaseTrustKeyConfigured ? 'تنظیم‌شده' : 'تنظیم نشده — در نبود کلید، تأیید بسته متوقف می‌شود' }}</span></p>
        <label for="release-file">فایل ZIP انتشار</label>
        <input id="release-file" type="file" accept=".zip,application/zip">
        <label for="release-sha256">مقدار SHA-256 مورد انتظار فایل ZIP کامل</label>
        <input id="release-sha256" type="text" inputmode="text" autocomplete="off" placeholder="۶۴ نویسه هگزادسیمال کوچک">
        <div class="upload-actions">
            <button type="button" id="release-upload-start" {{ $releaseTrustKeyConfigured && $extensions['zip'] ? '' : 'disabled' }}>بارگذاری / ادامه</button>
            <button type="button" id="release-upload-abort" disabled>لغو نشست</button>
            <button type="button" id="release-extract" disabled>استخراج در فضای موقت خصوصی</button>
            <button type="button" id="release-preview" disabled>پیش‌نمایش تغییرات فایل‌های زنده</button>
            <button type="button" id="release-plan" disabled>ایجاد برنامه بررسی اولیه</button>
            <button type="button" id="release-backup" disabled>ایجاد پشتیبان خصوصی و تأییدشده فایل‌ها</button>
            <button type="button" id="release-database-backup" disabled>ایجاد پشتیبان تأییدشده پایگاه داده MySQL</button>
            <button type="button" id="release-file-backup-download" disabled>دریافت پشتیبان تأییدشده فایل‌ها</button>
            <button type="button" id="release-database-backup-download" disabled>دریافت پشتیبان تأییدشده پایگاه داده</button>
            <button type="button" id="release-verify-backup-pair" disabled>تأیید مجموعه پشتیبان‌ها</button>
        </div>
        <progress id="release-upload-progress" max="100" value="0"></progress>
        <p id="release-upload-status" class="muted" role="status" aria-live="polite">هیچ بسته‌ای انتخاب نشده است.</p>
        <div id="release-change-preview" class="release-preview" aria-live="polite"></div>
        <p id="release-plan-status" class="muted" role="status" aria-live="polite">هنوز برنامه بررسی اولیه ایجاد نشده است.</p>
    </section>

    <section class="panel">
        <h2>وضعیت به‌روزرسان</h2>
        <p><span class="state">دریافت خصوصی + استخراج ایزوله + پیش‌نمایش فقط‌خواندنی تغییرات</span></p>
        <p>بارگذاری بخش‌بخش قابل ادامه، تأیید امضای بسته، استخراج خصوصی ایزوله و مقایسه صفحه‌بندی‌شده و فقط‌خواندنی با فایل‌های زنده برای مدیران ارشد فراهم است. پیش‌نمایش فایل‌های مانیفست را به جدید، جایگزین یا بدون تغییر دسته‌بندی می‌کند، ساختار استخراج‌شده را اعتبارسنجی می‌کند و بدون نوشتن روی مسیرهای زنده، مقادیر SHA-256 را نشان می‌دهد. بررسی اولیه می‌تواند نسخه پشتیبان خصوصی فایل‌ها و پایگاه داده MySQL را با کنترل چک‌سام ایجاد کند. خروجی پایگاه داده به MySQL با جداول InnoDB نیاز دارد و در صورت وجود view، trigger، routine یا event متوقف می‌شود. هیچ‌یک از پشتیبان‌ها فایل زنده را تغییر نمی‌دهد. فایل‌های بارگذاری‌شده کاربران و وضعیت سرویس‌دهندگان خارجی شامل پشتیبان نیستند؛ بازیابی، جایگزینی، حذف، مهاجرت، فعال‌سازی و بازگشت نسخه همچنان غیرفعال هستند.</p>
    </section>

    <p><a href="{{ route('admin.dashboard') }}">← بازگشت به مدیریت</a></p>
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
        if (!response.ok) throw new Error(body.message || ('درخواست ناموفق بود (' + response.status + ')'));
        return body;
    };
    const keyFor = (file, sha) => 'nexora-release-upload:' + [file.name, file.size, file.lastModified, sha].join(':');

    startButton.addEventListener('click', async () => {
        if (busy) return;
        const file = fileInput.files?.[0];
        const expectedHash = hashInput.value.trim().toLowerCase();
        if (!file || !/^[a-f0-9]{64}$/.test(expectedHash)) {
            setStatus('یک فایل ZIP انتخاب کنید و مقدار ۶۴ نویسه‌ای SHA-256 آن را وارد کنید.');
            return;
        }
        if (!file.name.toLowerCase().endsWith('.zip') || file.size < 1 || file.size > maxBytes) {
            setStatus('فایل انتخاب‌شده ZIP نیست یا از حداکثر اندازه مجاز برنامه بزرگ‌تر است.');
            return;
        }
        if (!window.crypto?.subtle) {
            setStatus('قابلیت رمزنگاری امن مرورگر در دسترس نیست. از HTTPS و مرورگر پشتیبانی‌شده استفاده کنید.');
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
                        setStatus('این بسته قبلاً تأیید و به‌صورت خصوصی ذخیره شده است. نسخه: ' + (session.version || 'نامشخص') + '.');
                        return;
                    }
                    if (session.status === 'assembling') {
                        setStatus('سرور در حال سرهم‌سازی و تأیید این بسته است. برای مشاهده نتیجه، کمی بعد صفحه را تازه‌سازی کنید.');
                        return;
                    }
                    if (session.status === 'rejected') {
                        localStorage.removeItem(storageKey);
                        activeUpload = null;
                        setStatus('تأیید بسته قبلی رد شده است. پیش از شروع نشست جدید، مقدار SHA-256 و امضای انتشار را بررسی کنید.');
                        return;
                    }
                    if (session.status !== 'uploading') throw new Error('نشست ذخیره‌شده بارگذاری دیگر فعال نیست.');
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
                setStatus('بخش بارگذاری‌شده ' + (index + 1) + ' از ' + session.chunk_count + '.');
            }
            setStatus('همه بخش‌ها دریافت شدند. در حال بررسی امضای بایگانی و فهرست فایل‌ها…');
            const completed = await request(url(panel.dataset.completeUrl, activeUpload), { method: 'POST' });
            localStorage.removeItem(storageKey);
            activeUpload = null;
            abortButton.disabled = true;
            lastVerifiedUpload = completed.upload_id;
            localStorage.setItem('nexora-release-verified-upload', lastVerifiedUpload);
            extractButton.disabled = false;
            previewButton.disabled = false;
            planButton.disabled = false;
            setStatus('امضای بسته تأیید و فایل به‌صورت خصوصی ذخیره شد. نسخه: ' + (completed.version || 'نامشخص') + '. اکنون می‌توانید آن را در فضای موقت خصوصی و ایزوله استخراج کنید.');
        } catch (error) {
            setStatus(error.message + ' برای ادامه در زمان دیگر، همان فایل و مقدار SHA-256 را انتخاب کنید.');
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
            setStatus('نسخه تأییدشده در فضای موقت خصوصی استخراج شد: ' + result.extraction_path + '. برنامه زنده تغییری نکرده و فعال‌سازی انجام نشده است.');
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
        note.textContent = 'Snapshot generated ' + data.generated_at + '. هیچ فایلی تغییر نکرده است. این پیش‌نمایش، فایل‌های زنده را رزرو یا قفل نمی‌کند.';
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
        pageLabel.textContent = 'Page ' + data.pagination.page + ' از ' + data.pagination.last_page + ' (' + data.pagination.total + ' files)';
        const next = document.createElement('button');
        next.type = 'button'; next.textContent = 'Next'; next.disabled = data.pagination.page >= data.pagination.last_page;
        next.addEventListener('click', () => loadPreview(data.pagination.page + 1));
        pager.append(previous, pageLabel, next);
        const warning = document.createElement('p');
        warning.className = 'notice';
        warning.textContent = 'Important: this is a point-in-time comparison only. Only deletions explicitly listed in the signed manifest are shown; none are performed. هیچ فایلی کپی یا جایگزین نمی‌شود و فعال‌سازی یا بازگشت نسخه در دسترس نیست.';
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
            setStatus('پیش‌نمایش فقط‌خواندنی آماده است. هیچ فایلی در برنامه زنده تغییر نکرده است.');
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
        planStatus.textContent = 'در حال ایجاد تصویر اولیه امضاشده و فقط‌خواندنی…';
        try {
            const created = await request(url(panel.dataset.planUrl, lastVerifiedUpload), { method: 'POST' });
            planStatus.textContent = 'برنامه ' + created.plan_id + ' آماده شد. در حال بررسی دوباره وضعیت فایل‌های زنده…';
            const checked = await request(url(panel.dataset.revalidatePlanUrl, created.plan_id), { method: 'POST' });
            planStatus.textContent = 'برنامه ' + checked.plan_id + ' · ' + checked.status.toUpperCase() +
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
                planStatus.textContent += ' پس از بررسی تغییرات زنده، برنامه جدیدی ایجاد کنید.';
            }
        } catch (error) {
            planStatus.textContent = error.message + ' هیچ فایلی در برنامه زنده تغییر نکرده است.';
        } finally {
            busy = false;
            planButton.disabled = false;
        }
    });




    backupButton.addEventListener('click', async () => {
        if (!activePlanId || busy) return;
        busy = true;
        backupButton.disabled = true;
        planStatus.textContent = 'در حال تهیه نسخه پشتیبان خصوصی از فایل‌هایی که جایگزین یا حذف می‌شوند و بررسی SHA-256 هر فایل…';
        try {
            const result = await request(url(panel.dataset.backupPlanUrl, activePlanId), { method: 'POST' });
            planStatus.textContent = 'نسخه پشتیبان ' + result.backup_id + ' · ' + result.status.toUpperCase() +
                ' · ' + result.file_count + ' files · ' + result.archive_bytes + ' bytes · SHA-256 ' + result.archive_sha256 +
                '. Live files changed: no. Database included: no. Activation and rollback are still disabled.';
            localStorage.setItem('nexora-release-file-backup-ready', '1');
            databaseBackupButton.disabled = false;
            fileBackupDownloadButton.disabled = false;
        } catch (error) {
            planStatus.textContent = error.message + ' هیچ فایلی در برنامه زنده تغییر نکرده است.';
            backupButton.disabled = false;
        } finally {
            busy = false;
        }
    });


    databaseBackupButton.addEventListener('click', async () => {
        if (!activePlanId || busy) return;
        busy = true;
        databaseBackupButton.disabled = true;
        planStatus.textContent = 'در حال خروجی‌گرفتن از تصویر سازگار MySQL در فضای خصوصی gzip و بررسی بایگانی فشرده…';
        try {
            const result = await request(url(panel.dataset.databaseBackupPlanUrl, activePlanId), { method: 'POST' });
            planStatus.textContent = 'پشتیبان پایگاه داده ' + result.backup_id + ' · ' + result.status.toUpperCase() +
                ' · ' + result.table_count + ' tables · ' + result.row_count + ' rows · ' + result.archive_bytes +
                ' compressed bytes · SHA-256 ' + result.archive_sha256 +
                '. Database included: yes. Live files changed: no. User-uploaded files and external provider state are not included; restore and activation remain disabled.';
            localStorage.setItem('nexora-release-database-backup-ready', '1');
            databaseBackupDownloadButton.disabled = false;
            verifyBackupPairButton.disabled = false;
        } catch (error) {
            planStatus.textContent = error.message + ' هیچ فایلی در برنامه زنده تغییر نکرده است.';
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
        planStatus.textContent = 'در حال خواندن دوباره هر دو بایگانی خصوصی و بررسی مانیفست و مقادیر SHA-256 آن‌ها…';
        try {
            const result = await request(url(panel.dataset.verifyBackupPairUrl, activePlanId), { method: 'POST' });
            planStatus.textContent = 'مجموعه پشتیبان‌ها تأیید شد · ' + result.verification_id +
                ' · file SHA-256 ' + result.file_archive_sha256 +
                ' · database SHA-256 ' + result.database_archive_sha256 +
                ' · verified ' + result.verified_at +
                '. Live files changed: no. Database restored: no.';
        } catch (error) {
            planStatus.textContent = error.message + ' هیچ فایل زنده یا محتوای پایگاه داده‌ای تغییر نکرده است.';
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
            setStatus('نشست بارگذاری لغو و بخش‌های خصوصی حذف شدند.');
            progress.value = 0;
        } catch (error) {
            setStatus(error.message);
        } finally {
            busy = false;
        }
    });
})();
</script>

<script src="{{ asset('js/nexora-theme.js') }}" defer></script></body>
</html>
