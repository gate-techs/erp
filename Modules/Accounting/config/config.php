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

    /*
    |--------------------------------------------------------------------------
    | Receipt and payment vouchers
    |--------------------------------------------------------------------------
    | journals: codes of the journals they are kept in. An entity without them uses its general journal.
    | money_prefixes: codes of the accounts that hold money (custody, cards, platforms, banks, cash box).
    | refund_accounts: codes of the accounts a refund to a student is charged to.
    */
    'vouchers' => [
        'journals' => ['receipt' => 'RCV', 'payment' => 'DSB'],
        'money_prefixes' => ['1101', '111111', '111112', '111114', '111115', '111116', '111117'],
        'refund_accounts' => ['4111111002', '4111121002'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Registration forms report (by account code)
    |--------------------------------------------------------------------------
    | The accounts an entry of a registration form uses. A form paid before its
    | academic year starts is kept in the advance accounts until its fees are posted.
    */
    'registration_forms' => [
        'accounts' => [
            'receivable' => ['1113111001'],
            'registration' => ['4111121001'],
            'tuition' => ['4111111001'],
            'registration_discount' => ['5211361001'],
            'tuition_discount' => ['5211361002'],
            'registration_advance' => ['2114121001'],
            'tuition_advance' => ['2114131001'],
            'refunds' => ['4111111002', '4111121002'],
            // Fees settled between the accounts of the students, without a receipt
            'settlement' => ['900007'],
        ],
    ],
];
