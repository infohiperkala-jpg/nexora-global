# Media library and uploads

The Super Admin media library is available at `/admin/media`.

## Upload policy

- Accepts JPG, PNG, WebP and GIF images only; SVG, HTML, scripts and archives are rejected.
- Maximum 12 files per request and 5 MB per file.
- Random UUID filenames are generated; the client-supplied filename is metadata only.
- Stores files under `public/uploads/media`, with an Apache `.htaccess` rule disabling directory indexes and denying script extensions.
- Records MIME type, byte size, image dimensions, SHA-256 checksum, uploader, collection and alt text in `media_assets`.
- Deletion is restricted to paths within the media upload directory and blocked when the file is referenced by catalog or CMS content.

## Product images

Vendor product forms already support up to eight JPG/PNG/WebP images, each up to 4 MB, stored under `public/uploads/products`. The product image directory also disables indexes and blocks PHP execution. Product gallery ordering and primary-image behavior are retained.

## Shared-hosting notes

No queue worker, image proxy, Node.js build step or symbolic link is required for these upload paths. Ensure PHP's `file_uploads`, `upload_max_filesize` (at least 5M), `post_max_size` (greater than the combined request size) and writable permissions for `public/uploads/media` are configured. Back up uploaded files as well as the database.

## Current limitations

Thumbnails, automatic WebP conversion, CDN integration, duplicate-file elimination, and automatic cleanup of orphaned media are not enabled. These require additional compatibility and lifecycle work and must not be assumed to be active.
