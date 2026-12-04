<?php

return [
    /*
     * Reports & Analytics reads existing data read-only. Access control reuses
     * the existing per-module policies (Sale, Purchase, Product, Party,
     * CashAccount, Accounting); no parallel permission system is introduced.
     */
    'per_page' => 15,
];
