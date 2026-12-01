<?php

return [
    // Configure the PEM-encoded RSA public key out-of-band. Never trust a key
    // supplied by an uploaded package. An empty value deliberately fails closed.
    'public_key' => env('NEXORA_RELEASE_PUBLIC_KEY', ''),
    // Conservative archive limits; these do not guarantee a matching HTTP upload limit.
    'archive' => [
        'max_archive_bytes' => (int) env('NEXORA_RELEASE_MAX_ARCHIVE_BYTES', 2147483648),
        'max_expanded_bytes' => (int) env('NEXORA_RELEASE_MAX_EXPANDED_BYTES', 2147483648),
        'max_file_bytes' => (int) env('NEXORA_RELEASE_MAX_FILE_BYTES', 536870912),
        'max_entries' => (int) env('NEXORA_RELEASE_MAX_ENTRIES', 10001),
        'max_compression_ratio' => (int) env('NEXORA_RELEASE_MAX_COMPRESSION_RATIO', 200),
        'max_manifest_bytes' => (int) env('NEXORA_RELEASE_MAX_MANIFEST_BYTES', 1048576),
    ],
];
