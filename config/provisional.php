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
];
