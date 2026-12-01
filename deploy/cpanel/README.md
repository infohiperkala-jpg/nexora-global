# cPanel public_html bridge

This template supports the existing private application layout:

\`\`\`text
/home/CPANEL_USER/
├── nexora_app/       # full Laravel project, including vendor and .env
└── public_html/      # only public bridge and copied public assets
\`\`\`

## Install without SSH

1. Upload and extract the cPanel ZIP into \`/home/CPANEL_USER/nexora_app\`.
2. In cPanel File Manager, open \`nexora_app/deploy/cpanel/public_html/\`.
3. Copy \`index.php\`, \`install.php\` and \`.htaccess\` into \`/home/CPANEL_USER/public_html/\`.
4. Copy every other public asset from \`nexora_app/public/\` into \`public_html/\` (for example \`css/\`, \`js/\`, images, icons and other static files). Do not overwrite the bridge \`index.php\`, bridge \`install.php\` or \`.htaccess\`.
5. Enable SSL for the domain and open \`https://YOUR-DOMAIN/install.php\`.
6. Create a brand-new empty MySQL database and user in cPanel. Enter those credentials, the site URL, and the first Super Admin details into the installer.
7. After the success screen, delete \`public_html/install.php\` and \`nexora_app/public/install.php\`. Keep \`nexora_app\` outside \`public_html\`.
8. Open the domain and sign in with the Super Admin account created by the installer.

The bridge expects the private directory name \`nexora_app\` as shown above. If you choose a different directory name, update the path in both bridge PHP files before copying them.

## Security notes

- The private application directory contains \`.env\`, \`vendor/\`, SQL installer and private storage. It must not be moved under \`public_html\`.
- Never upload \`.env\` into the public directory.
- The installer refuses a non-empty database and refuses to overwrite an existing \`.env\`.
- Do not import \`INSTALL_ALL.sql\` manually and then run the installer; the installer performs the SQL import itself.
- If installation stops after SQL import begins, do not retry against that partially populated database. Create a new empty database and start again after checking the cause.
- The web installer requires PHP 8.3+ and PDO MySQL; the tested cPanel package is built on PHP 8.4.
- The installer lock is stored in private application storage. Deleting the installer PHP files after success is still required.

## Static assets

The bridge serves Laravel requests, while static files must physically exist under \`public_html\`. Copy the complete contents of the app's public asset directories, excluding the three bridge files listed above. Re-copy changed assets when applying a future release.


## Laravel scheduler for private release-upload cleanup

If you use the Super Admin release-upload page, configure a cPanel Cron Job to run Laravel's scheduler once per minute. In cPanel, use the PHP CLI binary recommended by the hosting provider; the executable path varies between hosts. Example command (replace the account path and PHP binary as needed):

```sh
/usr/local/bin/php -q /home/CPANEL_USER/nexora_app/artisan schedule:run >/dev/null 2>&1
```

The application schedules the bounded `releases:prune-uploads` cleanup command hourly and `releases:recover-assemblies` every ten minutes. Recovery waits until an assembly has been inactive for at least 15 minutes, then takes the same private per-upload file lock used by the live assembler. A still-running assembly is skipped; a complete archive is rechecked against its whole-file SHA-256 and signed ZIP manifest before being marked verified. A missing, truncated or invalid archive is rejected and its private staged files are removed. Without the cPanel cron entry, neither task runs automatically and stale private chunks may continue using disk quota.

The release upload control also requires an out-of-band RSA public key in the private `nexora_app/.env` as `NEXORA_RELEASE_PUBLIC_KEY`. Do not copy the trust key from the uploaded ZIP. No release signing keypair or official production release package is provisioned by this repository yet.


## Private release extraction (no activation)

After a signed package is verified, a Super Admin may use **Extract to private staging**. Files are streamed one at a time into:

```text
nexora_app/storage/app/private/release-staging/UPLOAD_UUID/extracted/
```

The extraction service rechecks the whole-archive SHA-256 and trusted signed manifest, revalidates every extracted file's byte count and SHA-256, rejects symlinks and special files, and writes files with private permissions. A separate temporary directory is atomically renamed into place only after extraction succeeds. Repeated extraction checks the existing tree against the signed inventory.

This is an isolated private staging tree only. It does not copy files into the Laravel application, public_html, or any live path; it does not execute uploaded PHP, run migrations, enter maintenance mode, back up the database, activate a release, or provide rollback. Extraction is a web request and can still be interrupted by host execution-time or disk-quota limits; an interrupted temporary tree is discarded on retry. Do not manually copy staged files into the live application.


## Read-only release change preview

After a verified package has been extracted to private staging, the Super Admin version-updates page can compare its signed file inventory with the current application. It reports added, replaced and unchanged files, including current and release SHA-256 values, and paginates large inventories. The preview validates the staged tree and does not write to the live application. It does not infer deletions, reserve target files, create backups, replace files, run migrations, activate releases or provide rollback. It is not a deploy operation.
