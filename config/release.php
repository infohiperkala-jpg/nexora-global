<?php

return [
    // Configure the PEM-encoded RSA public key out-of-band. Never trust a key
    // supplied by an uploaded package. An empty value deliberately fails closed.
    'public_key' => env('NEXORA_RELEASE_PUBLIC_KEY', ''),
];
