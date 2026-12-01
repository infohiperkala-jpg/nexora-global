<?php

return [
    // Configure the PEM-encoded RSA public key out-of-band. Never trust a key
    // supplied by an uploaded package. An empty value deliberately fails closed.
    'public_key' => env('NEXORA_RELEASE_PUBLIC_KEY', ''),
    'plan_ttl_minutes' => (int) env('NEXORA_RELEASE_PLAN_TTL_MINUTES', 30),
    // Conservative archive limits; these do not guarantee a matching HTTP upload limit.
    'archive' => [
        'max_archive_bytes' => (int) env('NEXORA_RELEASE_MAX_ARCHIVE_BYTES', 2147483648),
        'max_expanded_bytes' => (int) env('NEXORA_RELEASE_MAX_EXPANDED_BYTES', 2147483648),
        'max_file_bytes' => (int) env('NEXORA_RELEASE_MAX_FILE_BYTES', 536870912),
        'max_entries' => (int) env('NEXORA_RELEASE_MAX_ENTRIES', 10001),
        'max_compression_ratio' => (int) env('NEXORA_RELEASE_MAX_COMPRESSION_RATIO', 200),
        'max_manifest_bytes' => (int) env('NEXORA_RELEASE_MAX_MANIFEST_BYTES', 1048576),
    ],
    // Chunk size is deliberately modest so shared-host PHP request limits can be
    // configured per request. A 2 GB total cap is a policy ceiling, not a promise
    // that the hosting provider permits such an upload or has sufficient quota.
    'upload' => [
        'max_total_bytes' => (int) env('NEXORA_RELEASE_UPLOAD_MAX_TOTAL_BYTES', 2147483648),
        'max_chunk_bytes' => (int) env('NEXORA_RELEASE_UPLOAD_MAX_CHUNK_BYTES', 1048576),
        'max_chunks' => (int) env('NEXORA_RELEASE_UPLOAD_MAX_CHUNKS', 2048),
        'ttl_minutes' => (int) env('NEXORA_RELEASE_UPLOAD_TTL_MINUTES', 1440),
    ],
    // File snapshots are private and bounded. Host disk quotas may be lower
    // than free-space reports, so these are application ceilings only.
    'backup' => [
        'max_total_bytes' => (int) env('NEXORA_RELEASE_BACKUP_MAX_TOTAL_BYTES', 2147483648),
        'max_manifest_bytes' => (int) env('NEXORA_RELEASE_BACKUP_MAX_MANIFEST_BYTES', 16777216),
        'max_files' => (int) env('NEXORA_RELEASE_BACKUP_MAX_FILES', 10000),
    ],
    // MySQL logical snapshots are streamed through gzip; unsupported schema
    // objects and non-InnoDB tables fail closed rather than being omitted.
    'database_backup' => [
        'max_total_bytes' => (int) env('NEXORA_RELEASE_DB_BACKUP_MAX_TOTAL_BYTES', 2147483648),
        'max_tables' => (int) env('NEXORA_RELEASE_DB_BACKUP_MAX_TABLES', 1000),
        'max_rows' => (int) env('NEXORA_RELEASE_DB_BACKUP_MAX_ROWS', 10000000),
        'gzip_level' => (int) env('NEXORA_RELEASE_DB_BACKUP_GZIP_LEVEL', 6),
    ],
];
