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
    | Aging of receivables and payables (by account code prefix)
    |--------------------------------------------------------------------------
    | The accounts of the customers and of the suppliers: in the standard chart, then
    | in the chart of Happy Land.
    */
    'aging' => [
        'receivable_prefixes' => ['1104', '1113111'],
        'payable_prefixes' => ['2101', '2113111'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Student collections (by account code prefix)
    |--------------------------------------------------------------------------
    | A student's credit counts as money collected when the other side of its entry
    | is one of these accounts: cash, banks and payment platforms, and the money a
    | sister company received. Anything else (discount, bad debt, clearing account)
    | is a settlement without money.
    */
    'student_collections' => [
        'money_prefixes' => ['1101', '1111', '111319'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Sections of the financial statements (by account code)
    |--------------------------------------------------------------------------
    | An account belongs to the section that names it or the nearest account above it.
    | What no section names is an operating expense or revenue in the income statement,
    | and non-current in the balance sheet.
    */
    'statements' => [
        'income_statement' => [
            // Refunds and discounts, taken off the revenue
            'deductions' => [
                '4111111002', '4111111003', '4111121002', '4111141004', '4112111003', '4112151002', '4112211004',
                '4112271002', '4112271004', '4112271006', '4112271008', '4112271010', '4112301003', '4112321003',
                '4112331005', '4112331006', '4112331007', '4112351002', '4112371002', '4112381002', '4112401002',
                '521136',
            ],
            // Academic costs, and the costs of goods and activities (some are kept among the revenue accounts)
            'direct_costs' => [
                '51', '521134', '521135',
                '411212', '411214', '411216', '411218', '411220', '411222', '411224', '411228', '411234', '411236',
                '4112311002', '4112321002', '4112411002',
            ],
            'finance_costs' => ['54', '5211121002'],
        ],
        'balance_sheet' => [
            'current_assets' => ['11'],
            'current_liabilities' => ['21'],
            // Clearing accounts: not assets, shown on their own until they are settled
            'clearing' => ['9'],
        ],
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
