<?php

return [
    /*
     * Server lock for the PROVISIONAL finance features (Shakir Part C and Step 5): goods receipts, GRNI posting,
     * three-way blocking, stock counts and every Step 5 preview. While this is false (the default, and the value
     * for live until the accounts team has validated the rules), every such feature is treated as switched off,
     * whatever the company setting says, and nobody can switch one on. Set FINANCE_PROVISIONAL_FEATURES=true only
     * on a server where these features may be tried.
     */
    'finance' => (bool) env('FINANCE_PROVISIONAL_FEATURES', false),

    /*
     * Per-feature server allow-list: a comma list of provisional switch keys (for example
     * FINANCE_PROVISIONAL_ALLOW=depreciation_posting_enabled). Each key listed is unlocked on its own, as if the
     * lock above were open for that key only; every other key stays locked. Parsed here, so it works with
     * config:cache. Default empty.
     */
    'allow' => array_values(array_filter(array_map('trim', explode(',', (string) env('FINANCE_PROVISIONAL_ALLOW', ''))))),

    /*
     * Separate server lock for the two finance emails (customer statement email, scheduled report emails; Shakir
     * #22 and #65). Opening it does not open any other provisional feature. Default false.
     */
    'email' => (bool) env('FINANCE_EMAIL_DELIVERY', false),

    /* Scheduled reports are due at this hour in this time zone (not the server default). */
    'email_timezone' => env('FINANCE_EMAIL_TIMEZONE', 'Asia/Qatar'),
    'report_send_hour' => (int) env('FINANCE_REPORT_SEND_HOUR', 6),
];
