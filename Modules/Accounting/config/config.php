<?php

return [
    'name' => 'Accounting',

    /*
    |--------------------------------------------------------------------------
    | Financial action notifications
    |--------------------------------------------------------------------------
    | Every financial action (journal entry created / posted / cancelled /
    | reversed, opening balances, bank reconciliation, payment matching, payroll
    | approval and disbursement, fiscal year and lock date changes) sends an
    | email to the users whose role is the accountant role.
    */
    'financial_notifications' => [
        'enabled' => env('ACCOUNTING_FINANCIAL_EMAILS', true),

        // Role names (Spatie roles.name / name_ar / name_en) treated as "المحاسب".
        'roles' => [
            'محاسب',
            'accountant',
            'accountant_manager',
            'مدير الحسابات',
            'Accountant',
        ],

        // Extra fixed addresses that always receive the notification.
        'extra_emails' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Cash flow classification (by account code prefix)
    |--------------------------------------------------------------------------
    | The prefixes below match resources/data/standard_chart_of_accounts.php.
    */
    'cash_flow' => [
        'cash_prefixes' => ['1101'],
        'receivable_prefixes' => ['1104', '1105'],
        'payable_prefixes' => ['2101', '2104'],
        'current_asset_prefixes' => ['1106', '1107', '1108'],
        'current_liability_prefixes' => ['2102', '2103', '2105'],
        'investing_prefixes' => ['12'],
        'financing_prefixes' => ['3', '22', '23'],
    ],
];
