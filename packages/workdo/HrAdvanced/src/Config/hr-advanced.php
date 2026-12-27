<?php

return [
    /*
     * Scans, attachments, signatures and archived PDFs are encrypted at rest (AES-256-GCM, a fresh key per file).
     * Leave scan_key empty to derive the master key from APP_KEY. Set HR_ADVANCED_SCAN_KEY (base64:... with 32 bytes, or any long
     * passphrase) to make the files independent of APP_KEY. To change the key, put the new one in scan_key and the old ones in
     * HR_ADVANCED_SCAN_KEY_PREVIOUS (comma separated; the word "app" stands for the key derived from APP_KEY), then run
     * `php artisan hra:scans-encrypt --rekey`. Keep a copy of the key apart from the database backup: without it the files cannot be read.
     */
    'scan_key' => env('HR_ADVANCED_SCAN_KEY'),
    'scan_previous_keys' => env('HR_ADVANCED_SCAN_KEY_PREVIOUS'),

    /*
     * Push notifications are only ever sent to the push services of the big browsers. A device address (endpoint) whose host is not
     * listed here is refused, so nobody can make the server call an arbitrary web address. A host matches itself and its sub-domains.
     */
    'push_allowed_hosts' => [
        'fcm.googleapis.com', 'android.googleapis.com', 'push.services.mozilla.com', 'push.apple.com', 'notify.windows.com',
    ],
];
