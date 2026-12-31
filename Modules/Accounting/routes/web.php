<?php

use Modules\Accounting\Http\Controllers\AccountingDashboardController;
use Modules\Accounting\Http\Controllers\AccountController;
use Modules\Accounting\Http\Controllers\EntityController;
use Modules\Accounting\Http\Controllers\FiscalYearController;
use Modules\Accounting\Http\Controllers\LockDateController;
use Modules\Accounting\Http\Controllers\JournalController;
use Modules\Accounting\Http\Controllers\JournalEntryController;

Route::middleware(['auth', 'verified'])->prefix('accounting')->as('accounting.')->group(function () {
    // Executive Dashboard (لوحة التحكم المحاسبية والمالية)
    Route::get('/', [AccountingDashboardController::class, 'index'])->name('index')->middleware('permission:accounting.dashboard.view');
    Route::get('dashboard', [AccountingDashboardController::class, 'index'])->name('dashboard')->middleware('permission:accounting.dashboard.view');
    Route::get('guide', [\Modules\Accounting\Http\Controllers\AccountingGuideController::class, 'index'])->name('guide')->middleware('permission:accounting.guide.view');

    // Entities (الكيانات المحاسبية)
    Route::middleware('permission:accounting.entities.view')->group(function () {
        Route::get('entities/data', [EntityController::class, 'data'])->name('entities.data');
        Route::get('entities', [EntityController::class, 'index'])->name('entities.index');
    });
    Route::middleware('permission:accounting.entities.create')->group(function () {
        // Entities are created/edited from the modal on the index screen.
        Route::get('entities/create', fn () => redirect()->route('accounting.entities.index'))->name('entities.create');
        Route::post('entities', [EntityController::class, 'store'])->name('entities.store');
    });
    Route::middleware('permission:accounting.entities.view')->group(function () {
        Route::get('entities/{entity}', [EntityController::class, 'show'])->whereNumber('entity')->name('entities.show');
    });
    Route::middleware('permission:accounting.entities.edit')->group(function () {
        Route::get('entities/{entity}/edit', fn ($entity) => redirect()->route('accounting.entities.index'))->name('entities.edit');
        Route::match(['put', 'patch'], 'entities/{entity}', [EntityController::class, 'update'])->name('entities.update');
    });
    Route::delete('entities/{entity}', [EntityController::class, 'destroy'])->name('entities.destroy')->middleware('permission:accounting.entities.delete');

    // Fiscal Years (السنوات المالية)
    Route::middleware('permission:accounting.fiscal-years.view')->group(function () {
        Route::get('fiscal-years/data', [FiscalYearController::class, 'data'])->name('fiscal-years.data');
        Route::get('fiscal-years', [FiscalYearController::class, 'index'])->name('fiscal-years.index');
    });
    Route::middleware('permission:accounting.fiscal-years.create')->group(function () {
        Route::get('fiscal-years/create', fn () => redirect()->route('accounting.fiscal-years.index'))->name('fiscal-years.create');
        Route::post('fiscal-years', [FiscalYearController::class, 'store'])->name('fiscal-years.store');
    });
    Route::middleware('permission:accounting.fiscal-years.view')->group(function () {
        Route::get('fiscal-years/{fiscal_year}', [FiscalYearController::class, 'show'])->whereNumber('fiscal_year')->name('fiscal-years.show');
    });
    Route::middleware('permission:accounting.fiscal-years.edit')->group(function () {
        Route::get('fiscal-years/{fiscal_year}/edit', fn ($fiscal_year) => redirect()->route('accounting.fiscal-years.index'))->name('fiscal-years.edit');
        Route::match(['put', 'patch'], 'fiscal-years/{fiscal_year}', [FiscalYearController::class, 'update'])->name('fiscal-years.update');
    });
    Route::delete('fiscal-years/{fiscal_year}', [FiscalYearController::class, 'destroy'])->name('fiscal-years.destroy')->middleware('permission:accounting.fiscal-years.delete');

    // Recurring entries (القيود المتكررة والاستحقاقات الشهرية)
    Route::prefix('recurring-entries')->as('recurring-entries.')->group(function () {
        Route::get('/', [\Modules\Accounting\Http\Controllers\RecurringEntryController::class, 'index'])
            ->name('index')->middleware('permission:accounting.journal-entries.view');
        Route::post('{entityId}', [\Modules\Accounting\Http\Controllers\RecurringEntryController::class, 'store'])
            ->whereNumber('entityId')->name('store')->middleware('permission:accounting.journal-entries.create');
        Route::put('{entityId}/{id}', [\Modules\Accounting\Http\Controllers\RecurringEntryController::class, 'update'])
            ->whereNumber('entityId')->whereNumber('id')->name('update')->middleware('permission:accounting.journal-entries.edit');
        Route::post('{entityId}/{id}/toggle', [\Modules\Accounting\Http\Controllers\RecurringEntryController::class, 'toggle'])
            ->whereNumber('entityId')->whereNumber('id')->name('toggle')->middleware('permission:accounting.journal-entries.edit');
        Route::delete('{entityId}/{id}', [\Modules\Accounting\Http\Controllers\RecurringEntryController::class, 'destroy'])
            ->whereNumber('entityId')->whereNumber('id')->name('destroy')->middleware('permission:accounting.journal-entries.delete');
    });

    // Prepaid expense amortization (جدولة المصروفات المقدمة)
    Route::prefix('prepaid-expenses')->as('prepaid-expenses.')->group(function () {
        $c = \Modules\Accounting\Http\Controllers\PrepaidExpenseController::class;
        Route::get('/', [$c, 'index'])->name('index')->middleware('permission:accounting.journal-entries.view');
        Route::get('{id}', [$c, 'show'])->whereNumber('id')->name('show')->middleware('permission:accounting.journal-entries.view');
        Route::post('entity/{entityId}', [$c, 'store'])->whereNumber('entityId')->name('store')->middleware('permission:accounting.journal-entries.create');
        Route::post('{id}/post-due', [$c, 'postDue'])->whereNumber('id')->name('post-due')->middleware('permission:accounting.journal-entries.create');
        Route::post('{id}/close', [$c, 'close'])->whereNumber('id')->name('close')->middleware('permission:accounting.journal-entries.create');
        Route::delete('{id}', [$c, 'destroy'])->whereNumber('id')->name('destroy')->middleware('permission:accounting.journal-entries.delete');
    });

    // Year-end closing (إقفال السنة المالية)
    Route::get('fiscal-years/{fiscal_year}/closing', [\Modules\Accounting\Http\Controllers\FiscalYearClosingController::class, 'preview'])
        ->whereNumber('fiscal_year')->name('fiscal-years.closing')->middleware('permission:accounting.fiscal-years.view');
    Route::post('fiscal-years/{fiscal_year}/closing', [\Modules\Accounting\Http\Controllers\FiscalYearClosingController::class, 'store'])
        ->whereNumber('fiscal_year')->name('fiscal-years.closing.store')->middleware('permission:accounting.fiscal-years.edit');
    Route::post('fiscal-years/{id}/toggle-status', [FiscalYearController::class, 'toggleStatus'])->name('fiscal-years.toggle-status')->middleware('permission:accounting.fiscal-years.toggle-status');

    // Lock Dates and Exceptions (تواريخ الإقفال وحماية الفترات)
    Route::get('lock-dates', [LockDateController::class, 'index'])->name('lock-dates.index')->middleware('permission:accounting.lock-dates.view');
    Route::put('lock-dates/{entityId}', [LockDateController::class, 'update'])->name('lock-dates.update')->middleware('permission:accounting.lock-dates.edit');
    Route::post('lock-dates/exceptions', [LockDateController::class, 'storeException'])->name('lock-dates.exceptions.store')->middleware('permission:accounting.lock-dates.exceptions.create');
    Route::post('lock-dates/exceptions/{id}/revoke', [LockDateController::class, 'revokeException'])->name('lock-dates.exceptions.revoke')->middleware('permission:accounting.lock-dates.exceptions.revoke');

    // Account Routing / Posting Rules Settings (إعدادات التوجيه المحاسبي)
    Route::get('posting-rules', [\Modules\Accounting\Http\Controllers\PostingRuleController::class, 'index'])
        ->name('posting-rules.index')->middleware('permission:accounting.posting-rules.view');
    Route::put('posting-rules/{entityId}', [\Modules\Accounting\Http\Controllers\PostingRuleController::class, 'update'])
        ->whereNumber('entityId')->name('posting-rules.update')->middleware('permission:accounting.posting-rules.edit');
    Route::post('posting-rules/{entityId}/run', [\Modules\Accounting\Http\Controllers\PostingRuleController::class, 'run'])
        ->whereNumber('entityId')->name('posting-rules.run')->middleware('permission:accounting.posting-rules.edit');

    // Deferred Revenue Recognition Settings (إعدادات تحويل الإيرادات المقدمة)
    Route::prefix('deferred-revenues')->as('deferred-revenues.')->group(function () {
        Route::get('/', [\Modules\Accounting\Http\Controllers\DeferredRevenueController::class, 'index'])
            ->name('index')->middleware('permission:accounting.deferred-revenues.view');
        Route::post('/', [\Modules\Accounting\Http\Controllers\DeferredRevenueController::class, 'store'])
            ->name('store')->middleware('permission:accounting.deferred-revenues.create');
        Route::put('/{deferredRevenue}', [\Modules\Accounting\Http\Controllers\DeferredRevenueController::class, 'update'])
            ->whereNumber('deferredRevenue')->name('update')->middleware('permission:accounting.deferred-revenues.edit');
        Route::delete('/{deferredRevenue}', [\Modules\Accounting\Http\Controllers\DeferredRevenueController::class, 'destroy'])
            ->whereNumber('deferredRevenue')->name('destroy')->middleware('permission:accounting.deferred-revenues.delete');
        Route::post('/{deferredRevenue}/toggle-status', [\Modules\Accounting\Http\Controllers\DeferredRevenueController::class, 'toggleStatus'])
            ->whereNumber('deferredRevenue')->name('toggle-status')->middleware('permission:accounting.deferred-revenues.edit');
        Route::get('/{deferredRevenue}/preview', [\Modules\Accounting\Http\Controllers\DeferredRevenueController::class, 'preview'])
            ->whereNumber('deferredRevenue')->name('preview')->middleware('permission:accounting.deferred-revenues.view');
        Route::post('/{deferredRevenue}/execute', [\Modules\Accounting\Http\Controllers\DeferredRevenueController::class, 'execute'])
            ->whereNumber('deferredRevenue')->name('execute')->middleware('permission:accounting.deferred-revenues.execute');
        Route::post('/run-due', [\Modules\Accounting\Http\Controllers\DeferredRevenueController::class, 'runDue'])
            ->name('run-due')->middleware('permission:accounting.deferred-revenues.execute');
        Route::post('/seed-defaults', [\Modules\Accounting\Http\Controllers\DeferredRevenueController::class, 'seedDefaults'])
            ->name('seed-defaults')->middleware('permission:accounting.deferred-revenues.create');
    });

    // Fixed Assets & Automatic Depreciation (الأصول الثابتة والإهلاك التلقائي)
    Route::prefix('fixed-assets')->as('fixed-assets.')->group(function () {
        Route::get('/data', [\Modules\Accounting\Http\Controllers\FixedAssetController::class, 'data'])
            ->name('data')->middleware('permission:accounting.fixed-assets.view');
        Route::get('/', [\Modules\Accounting\Http\Controllers\FixedAssetController::class, 'index'])
            ->name('index')->middleware('permission:accounting.fixed-assets.view');
        Route::get('/create', [\Modules\Accounting\Http\Controllers\FixedAssetController::class, 'create'])
            ->name('create')->middleware('permission:accounting.fixed-assets.create');
        Route::post('/', [\Modules\Accounting\Http\Controllers\FixedAssetController::class, 'store'])
            ->name('store')->middleware('permission:accounting.fixed-assets.create');
        Route::get('/categories', [\Modules\Accounting\Http\Controllers\AssetCategoryController::class, 'index'])
            ->name('categories.index')->middleware('permission:accounting.fixed-assets.view');
        Route::get('/categories/create', [\Modules\Accounting\Http\Controllers\AssetCategoryController::class, 'create'])
            ->name('categories.create')->middleware('permission:accounting.fixed-assets.create');
        Route::post('/categories', [\Modules\Accounting\Http\Controllers\AssetCategoryController::class, 'store'])
            ->name('categories.store')->middleware('permission:accounting.fixed-assets.create');
        Route::get('/categories/{category}/edit', [\Modules\Accounting\Http\Controllers\AssetCategoryController::class, 'edit'])
            ->whereNumber('category')->name('categories.edit')->middleware('permission:accounting.fixed-assets.edit');
        Route::put('/categories/{category}', [\Modules\Accounting\Http\Controllers\AssetCategoryController::class, 'update'])
            ->whereNumber('category')->name('categories.update')->middleware('permission:accounting.fixed-assets.edit');
        Route::delete('/categories/{category}', [\Modules\Accounting\Http\Controllers\AssetCategoryController::class, 'destroy'])
            ->whereNumber('category')->name('categories.destroy')->middleware('permission:accounting.fixed-assets.delete');
        Route::get('/{fixedAsset}', [\Modules\Accounting\Http\Controllers\FixedAssetController::class, 'show'])
            ->whereNumber('fixedAsset')->name('show')->middleware('permission:accounting.fixed-assets.view');
        Route::get('/{fixedAsset}/edit', [\Modules\Accounting\Http\Controllers\FixedAssetController::class, 'edit'])
            ->whereNumber('fixedAsset')->name('edit')->middleware('permission:accounting.fixed-assets.edit');
        Route::put('/{fixedAsset}', [\Modules\Accounting\Http\Controllers\FixedAssetController::class, 'update'])
            ->whereNumber('fixedAsset')->name('update')->middleware('permission:accounting.fixed-assets.edit');
        Route::post('/{fixedAsset}/activate', [\Modules\Accounting\Http\Controllers\FixedAssetController::class, 'activate'])
            ->whereNumber('fixedAsset')->name('activate')->middleware('permission:accounting.fixed-assets.edit');
        Route::post('/{fixedAsset}/toggle-pause', [\Modules\Accounting\Http\Controllers\FixedAssetController::class, 'togglePause'])
            ->whereNumber('fixedAsset')->name('toggle-pause')->middleware('permission:accounting.fixed-assets.edit');
        Route::post('/{fixedAsset}/dispose', [\Modules\Accounting\Http\Controllers\FixedAssetController::class, 'dispose'])
            ->whereNumber('fixedAsset')->name('dispose')->middleware('permission:accounting.fixed-assets.dispose');
        Route::delete('/{fixedAsset}', [\Modules\Accounting\Http\Controllers\FixedAssetController::class, 'destroy'])
            ->whereNumber('fixedAsset')->name('destroy')->middleware('permission:accounting.fixed-assets.delete');
    });

    // Cost Centers (مراكز التكلفة)
    Route::middleware('permission:accounting.cost-centers.view')->group(function () {
        Route::get('cost-centers/data', [\Modules\Accounting\Http\Controllers\CostCenterController::class, 'data'])->name('cost-centers.data');
        Route::get('cost-centers/parents', [\Modules\Accounting\Http\Controllers\CostCenterController::class, 'getParentsByEntity'])->name('cost-centers.parents');
        Route::get('cost-centers/branches', [\Modules\Accounting\Http\Controllers\CostCenterController::class, 'getBranchesByEntity'])->name('cost-centers.branches');
        Route::get('cost-centers', [\Modules\Accounting\Http\Controllers\CostCenterController::class, 'index'])->name('cost-centers.index');
    });
    Route::middleware('permission:accounting.cost-centers.create')->group(function () {
        Route::get('cost-centers/create', fn () => redirect()->route('accounting.cost-centers.index'))->name('cost-centers.create');
        Route::post('cost-centers', [\Modules\Accounting\Http\Controllers\CostCenterController::class, 'store'])->name('cost-centers.store');
    });
    Route::middleware('permission:accounting.cost-centers.view')->group(function () {
        Route::get('cost-centers/{cost_center}', [\Modules\Accounting\Http\Controllers\CostCenterController::class, 'show'])->whereNumber('cost_center')->name('cost-centers.show');
    });
    Route::middleware('permission:accounting.cost-centers.edit')->group(function () {
        Route::get('cost-centers/{cost_center}/edit', fn ($cost_center) => redirect()->route('accounting.cost-centers.index'))->name('cost-centers.edit');
        Route::match(['put', 'patch'], 'cost-centers/{cost_center}', [\Modules\Accounting\Http\Controllers\CostCenterController::class, 'update'])->name('cost-centers.update');
    });
    Route::delete('cost-centers/{cost_center}', [\Modules\Accounting\Http\Controllers\CostCenterController::class, 'destroy'])->name('cost-centers.destroy')->middleware('permission:accounting.cost-centers.delete');
    Route::post('cost-centers/{id}/toggle-status', [\Modules\Accounting\Http\Controllers\CostCenterController::class, 'toggleStatus'])->name('cost-centers.toggle-status')->middleware('permission:accounting.cost-centers.toggle-status');

    // Journals (دفاتر اليومية)
    Route::middleware('permission:accounting.journals.view')->group(function () {
        Route::get('journals/data', [JournalController::class, 'data'])->name('journals.data');
        Route::get('journals', [JournalController::class, 'index'])->name('journals.index');
    });
    Route::middleware('permission:accounting.journals.create')->group(function () {
        Route::get('journals/create', [JournalController::class, 'create'])->name('journals.create');
        Route::post('journals', [JournalController::class, 'store'])->name('journals.store');
    });
    Route::middleware('permission:accounting.journals.view')->group(function () {
        Route::get('journals/{journal}', [JournalController::class, 'show'])->whereNumber('journal')->name('journals.show');
    });
    Route::middleware('permission:accounting.journals.edit')->group(function () {
        Route::get('journals/{journal}/edit', [JournalController::class, 'edit'])->name('journals.edit');
        Route::match(['put', 'patch'], 'journals/{journal}', [JournalController::class, 'update'])->name('journals.update');
    });
    Route::delete('journals/{journal}', [JournalController::class, 'destroy'])->name('journals.destroy')->middleware('permission:accounting.journals.delete');
    Route::post('journals/{id}/toggle-status', [JournalController::class, 'toggleStatus'])->name('journals.toggle-status')->middleware('permission:accounting.journals.toggle-status');

    // Cash & Bank Accounts (الخزائن والبنوك)
    Route::middleware('permission:accounting.cash-accounts.view')->group(function () {
        Route::get('cash-accounts/data', [\Modules\Accounting\Http\Controllers\CashAccountController::class, 'data'])->name('cash-accounts.data');
        Route::get('cash-accounts', [\Modules\Accounting\Http\Controllers\CashAccountController::class, 'index'])->name('cash-accounts.index');
    });
    Route::middleware('permission:accounting.cash-accounts.create')->group(function () {
        Route::get('cash-accounts/create', [\Modules\Accounting\Http\Controllers\CashAccountController::class, 'create'])->name('cash-accounts.create');
        Route::post('cash-accounts', [\Modules\Accounting\Http\Controllers\CashAccountController::class, 'store'])->name('cash-accounts.store');
    });
    Route::middleware('permission:accounting.cash-accounts.view')->group(function () {
        Route::get('cash-accounts/{cash_account}', [\Modules\Accounting\Http\Controllers\CashAccountController::class, 'show'])->whereNumber('cash_account')->name('cash-accounts.show');
    });
    Route::middleware('permission:accounting.cash-accounts.edit')->group(function () {
        Route::get('cash-accounts/{cash_account}/edit', [\Modules\Accounting\Http\Controllers\CashAccountController::class, 'edit'])->name('cash-accounts.edit');
        Route::match(['put', 'patch'], 'cash-accounts/{cash_account}', [\Modules\Accounting\Http\Controllers\CashAccountController::class, 'update'])->name('cash-accounts.update');
    });
    Route::delete('cash-accounts/{cash_account}', [\Modules\Accounting\Http\Controllers\CashAccountController::class, 'destroy'])->name('cash-accounts.destroy')->middleware('permission:accounting.cash-accounts.delete');
    Route::post('cash-accounts/{id}/toggle-status', [\Modules\Accounting\Http\Controllers\CashAccountController::class, 'toggleStatus'])->name('cash-accounts.toggle-status')->middleware('permission:accounting.cash-accounts.toggle-status');

    // Receipt and payment vouchers (سندات القبض والصرف)
    foreach (['receipt' => \Modules\Accounting\Http\Controllers\ReceiptVoucherController::class, 'payment' => \Modules\Accounting\Http\Controllers\PaymentVoucherController::class] as $voucher => $controller) {
        Route::controller($controller)->prefix("{$voucher}-vouchers")->as("{$voucher}-vouchers.")->group(function () use ($voucher) {
            $can = fn (string $action) => "permission:accounting.{$voucher}-vouchers.{$action}";

            Route::get('/', 'index')->name('index')->middleware([$can('view'), \Modules\Accounting\Http\Middleware\DefaultToOpenFiscalYear::class]);
            Route::get('create', 'create')->name('create')->middleware($can('create'));
            Route::get('party', 'party')->name('party')->middleware($can('create'));
            Route::get('students', 'students')->name('students')->middleware($can('create'));
            if ($voucher === 'receipt') {
                Route::get('sales-invoices', 'salesInvoices')->name('sales-invoices')->middleware($can('create'));
            }
            Route::post('/', 'store')->name('store')->middleware($can('create'));
            Route::get('{id}', 'show')->whereNumber('id')->name('show')->middleware($can('view'));
            Route::get('{id}/print', 'print')->whereNumber('id')->name('print')->middleware($can('view'));
            Route::get('{id}/edit', 'edit')->whereNumber('id')->name('edit')->middleware($can('create'));
            Route::put('{id}', 'update')->whereNumber('id')->name('update')->middleware($can('create'));
            Route::delete('{id}', 'destroy')->whereNumber('id')->name('destroy')->middleware($can('create'));
            Route::post('{id}/post', 'post')->whereNumber('id')->name('post')->middleware($can('post'));
            Route::post('{id}/reverse', 'reverse')->whereNumber('id')->name('reverse')->middleware($can('reverse'));
        });
    }

    // Journal Entries (القيود اليومية)
    Route::middleware('permission:accounting.journal-entries.view')->group(function () {
        Route::get('journal-entries/data', [JournalEntryController::class, 'data'])->name('journal-entries.data');
        Route::get('journal-entries', [JournalEntryController::class, 'index'])->name('journal-entries.index');
    });
    Route::middleware('permission:accounting.journal-entries.create')->group(function () {
        Route::get('journal-entries/create', [JournalEntryController::class, 'create'])->name('journal-entries.create');
        Route::post('journal-entries', [JournalEntryController::class, 'store'])->name('journal-entries.store');
    });
    Route::middleware('permission:accounting.journal-entries.view')->group(function () {
        Route::get('journal-entries/{journal_entry}', [JournalEntryController::class, 'show'])
            ->whereNumber('journal_entry')
            ->name('journal-entries.show');
    });
    Route::middleware('permission:accounting.journal-entries.edit')->group(function () {
        Route::get('journal-entries/{journal_entry}/edit', [JournalEntryController::class, 'edit'])->whereNumber('journal_entry')->name('journal-entries.edit');
        Route::match(['put', 'patch'], 'journal-entries/{journal_entry}', [JournalEntryController::class, 'update'])->whereNumber('journal_entry')->name('journal-entries.update');
    });
    Route::delete('journal-entries/{journal_entry}', [JournalEntryController::class, 'destroy'])->whereNumber('journal_entry')->name('journal-entries.destroy')->middleware('permission:accounting.journal-entries.delete');
    Route::post('journal-entries/{id}/post', [JournalEntryController::class, 'post'])->whereNumber('id')->name('journal-entries.post')->middleware('permission:accounting.journal-entries.post');
    Route::post('journal-entries/{id}/cancel', [JournalEntryController::class, 'cancel'])->whereNumber('id')->name('journal-entries.cancel')->middleware('permission:accounting.journal-entries.cancel');
    Route::post('journal-entries/{id}/reverse', [JournalEntryController::class, 'reverse'])->whereNumber('id')->name('journal-entries.reverse')->middleware('permission:accounting.journal-entries.reverse');
    Route::post('journal-entries/{id}/attachments', [JournalEntryController::class, 'storeAttachments'])->whereNumber('id')->name('journal-entries.attachments.store')->middleware('permission:accounting.journal-entries.edit');
    Route::delete('journal-entries/{id}/attachments/{attachmentId}', [JournalEntryController::class, 'destroyAttachment'])->whereNumber('id')->whereNumber('attachmentId')->name('journal-entries.attachments.destroy')->middleware('permission:accounting.journal-entries.edit');

    // Opening Balances (الأرصدة الافتتاحية)
    Route::prefix('opening-balances')->as('opening-balances.')->group(function () {
        Route::get('/', [\Modules\Accounting\Http\Controllers\OpeningBalanceController::class, 'index'])->name('index')->middleware('permission:accounting.opening-balances.view');
        Route::get('accounts', [\Modules\Accounting\Http\Controllers\OpeningBalanceController::class, 'getAccounts'])->name('accounts')->middleware('permission:accounting.opening-balances.view');
        Route::post('save', [\Modules\Accounting\Http\Controllers\OpeningBalanceController::class, 'save'])->name('save')->middleware('permission:accounting.opening-balances.create');
        Route::post('reopen', [\Modules\Accounting\Http\Controllers\OpeningBalanceController::class, 'reopen'])->name('reopen')->middleware('permission:accounting.opening-balances.reopen');
        Route::get('print', [\Modules\Accounting\Http\Controllers\OpeningBalanceController::class, 'print'])->name('print')->middleware('permission:accounting.opening-balances.print');
    });

    // Bank Reconciliations (التسويات البنكية)
    Route::middleware('permission:accounting.bank-reconciliations.view')->group(function () {
        Route::get('bank-reconciliations/data', [\Modules\Accounting\Http\Controllers\BankReconciliationController::class, 'data'])->name('bank-reconciliations.data');
        Route::get('bank-reconciliations/banks-by-entity', [\Modules\Accounting\Http\Controllers\BankReconciliationController::class, 'getBanksByEntity'])->name('bank-reconciliations.banks-by-entity');
        Route::get('bank-reconciliations/workspace-data', [\Modules\Accounting\Http\Controllers\BankReconciliationController::class, 'workspaceData'])->name('bank-reconciliations.workspace-data');
        Route::get('bank-reconciliations', [\Modules\Accounting\Http\Controllers\BankReconciliationController::class, 'index'])->name('bank-reconciliations.index');
    });
    Route::middleware('permission:accounting.bank-reconciliations.create')->group(function () {
        Route::get('bank-reconciliations/create', [\Modules\Accounting\Http\Controllers\BankReconciliationController::class, 'create'])->name('bank-reconciliations.create');
        Route::post('bank-reconciliations', [\Modules\Accounting\Http\Controllers\BankReconciliationController::class, 'store'])->name('bank-reconciliations.store');
    });
    Route::middleware('permission:accounting.bank-reconciliations.view')->group(function () {
        Route::get('bank-reconciliations/{bank_reconciliation}', [\Modules\Accounting\Http\Controllers\BankReconciliationController::class, 'show'])->whereNumber('bank_reconciliation')->name('bank-reconciliations.show');
    });
    Route::middleware('permission:accounting.bank-reconciliations.edit')->group(function () {
        Route::get('bank-reconciliations/{bank_reconciliation}/edit', [\Modules\Accounting\Http\Controllers\BankReconciliationController::class, 'edit'])->name('bank-reconciliations.edit');
        Route::match(['put', 'patch'], 'bank-reconciliations/{bank_reconciliation}', [\Modules\Accounting\Http\Controllers\BankReconciliationController::class, 'update'])->name('bank-reconciliations.update');
    });
    Route::delete('bank-reconciliations/{bank_reconciliation}', [\Modules\Accounting\Http\Controllers\BankReconciliationController::class, 'destroy'])->name('bank-reconciliations.destroy')->middleware('permission:accounting.bank-reconciliations.delete');
    Route::post('bank-reconciliations/{id}/reopen', [\Modules\Accounting\Http\Controllers\BankReconciliationController::class, 'reopen'])->name('bank-reconciliations.reopen')->middleware('permission:accounting.bank-reconciliations.reopen');
    Route::get('bank-reconciliations/{id}/print', [\Modules\Accounting\Http\Controllers\BankReconciliationController::class, 'print'])->name('bank-reconciliations.print')->middleware('permission:accounting.bank-reconciliations.print');

    // Payment Matchings (مطابقة وتخصيص المدفوعات)
    Route::middleware('permission:accounting.payment-matchings.view')->group(function () {
        Route::get('payment-matchings/data', [\Modules\Accounting\Http\Controllers\PaymentMatchingController::class, 'data'])->name('payment-matchings.data');
        Route::get('payment-matchings/accounts-by-entity', [\Modules\Accounting\Http\Controllers\PaymentMatchingController::class, 'getAccountsByEntity'])->name('payment-matchings.accounts-by-entity');
        Route::get('payment-matchings/unmatched-data', [\Modules\Accounting\Http\Controllers\PaymentMatchingController::class, 'unmatchedData'])->name('payment-matchings.unmatched-data');
        Route::get('payment-matchings', [\Modules\Accounting\Http\Controllers\PaymentMatchingController::class, 'index'])->name('payment-matchings.index');
    });
    Route::middleware('permission:accounting.payment-matchings.create')->group(function () {
        Route::get('payment-matchings/create', [\Modules\Accounting\Http\Controllers\PaymentMatchingController::class, 'create'])->name('payment-matchings.create');
        Route::post('payment-matchings', [\Modules\Accounting\Http\Controllers\PaymentMatchingController::class, 'store'])->name('payment-matchings.store');
    });
    Route::delete('payment-matchings/{id}', [\Modules\Accounting\Http\Controllers\PaymentMatchingController::class, 'destroy'])->name('payment-matchings.destroy')->middleware('permission:accounting.payment-matchings.delete');

    // Chart of Accounts (دليل / شجرة الحسابات)
    Route::middleware('permission:accounting.accounts.export')->group(function () {
        Route::get('accounts/template/download', [AccountController::class, 'downloadTemplate'])->name('accounts.template.download');
        Route::get('accounts/export', [AccountController::class, 'export'])->name('accounts.export');
    });
    Route::post('accounts/import', [AccountController::class, 'import'])->name('accounts.import')->middleware('permission:accounting.accounts.import');

    Route::middleware('permission:accounting.accounts.view')->group(function () {
        Route::get('accounts/data', [AccountController::class, 'data'])->name('accounts.data');
        Route::get('accounts/tree-data', [AccountController::class, 'treeData'])->name('accounts.tree-data');
        Route::get('accounts/suggest-code', [AccountController::class, 'suggestCode'])->name('accounts.suggest-code');
        Route::get('accounts/parents', [AccountController::class, 'parents'])->name('accounts.parents');
        Route::get('accounts', [AccountController::class, 'index'])->name('accounts.index');
        Route::get('accounts/balances', [AccountController::class, 'balances'])->name('accounts.balances');
    });
    Route::middleware('permission:accounting.accounts.create')->group(function () {
        // The chart of accounts is created from the modal on the index screen.
        Route::get('accounts/create', fn () => redirect()->route('accounting.accounts.index'))->name('accounts.create');
        Route::post('accounts', [AccountController::class, 'store'])->name('accounts.store');
    });
    Route::middleware('permission:accounting.accounts.view')->group(function () {
        Route::get('accounts/{account}', [AccountController::class, 'show'])->whereNumber('account')->name('accounts.show');
    });
    Route::middleware('permission:accounting.accounts.edit')->group(function () {
        Route::get('accounts/{account}/edit', fn ($account) => redirect()->route('accounting.accounts.index'))->name('accounts.edit');
        Route::match(['put', 'patch'], 'accounts/{account}', [AccountController::class, 'update'])->name('accounts.update');
    });
    Route::delete('accounts/{account}', [AccountController::class, 'destroy'])->name('accounts.destroy')->middleware('permission:accounting.accounts.delete');
    Route::post('accounts/{account}/toggle-status', [AccountController::class, 'toggleStatus'])->name('accounts.toggle-status')->middleware('permission:accounting.accounts.toggle-status');
    Route::post('accounts/{account}/toggle-deprecated', [AccountController::class, 'toggleDeprecated'])->name('accounts.toggle-deprecated')->middleware('permission:accounting.accounts.toggle-status');

    // Accounting Payrolls (اعتماد وصرف الرواتب وتوليد القيود)
    Route::prefix('payrolls')->as('payrolls.')->group(function () {
        Route::get('/', [\Modules\Accounting\Http\Controllers\AccountingPayrollController::class, 'index'])->name('index')->middleware('permission:accounting.journal-entries.view');
        Route::get('/{id}', [\Modules\Accounting\Http\Controllers\AccountingPayrollController::class, 'show'])->whereNumber('id')->name('show')->middleware('permission:accounting.journal-entries.view');
        Route::get('/{id}/cash-bank', [\Modules\Accounting\Http\Controllers\AccountingPayrollController::class, 'cashBank'])->whereNumber('id')->name('cash-bank')->middleware('permission:accounting.journal-entries.view');
        Route::get('/{id}/detailed', [\Modules\Accounting\Http\Controllers\AccountingPayrollController::class, 'detailed'])->whereNumber('id')->name('detailed')->middleware('permission:accounting.journal-entries.view');
        Route::get('/{id}/summary', [\Modules\Accounting\Http\Controllers\AccountingPayrollController::class, 'summary'])->whereNumber('id')->name('summary')->middleware('permission:accounting.journal-entries.view');
        Route::get('/{id}/print-detailed', [\Modules\Accounting\Http\Controllers\AccountingPayrollController::class, 'printDetailed'])->whereNumber('id')->name('print-detailed')->middleware('permission:accounting.journal-entries.view');
        Route::get('/{id}/export-detailed', [\Modules\Accounting\Http\Controllers\AccountingPayrollController::class, 'exportDetailed'])->whereNumber('id')->name('export-detailed')->middleware('permission:accounting.journal-entries.view');
        Route::get('/{id}/print-summary', [\Modules\Accounting\Http\Controllers\AccountingPayrollController::class, 'printSummary'])->whereNumber('id')->name('print-summary')->middleware('permission:accounting.journal-entries.view');
        Route::get('/{id}/export-summary', [\Modules\Accounting\Http\Controllers\AccountingPayrollController::class, 'exportSummary'])->whereNumber('id')->name('export-summary')->middleware('permission:accounting.journal-entries.view');
        Route::put('/{id}/items/{itemId}', [\Modules\Accounting\Http\Controllers\AccountingPayrollController::class, 'updateItem'])->whereNumber('id')->whereNumber('itemId')->name('items.update')->middleware('permission:accounting.journal-entries.create');
        Route::post('/{id}/return-to-hr', [\Modules\Accounting\Http\Controllers\AccountingPayrollController::class, 'returnToHr'])->whereNumber('id')->name('return-to-hr')->middleware('permission:accounting.journal-entries.create');
        Route::post('/{id}/approve', [\Modules\Accounting\Http\Controllers\AccountingPayrollController::class, 'approve'])->whereNumber('id')->name('approve')->middleware('permission:accounting.journal-entries.create');
        Route::post('/{id}/disburse', [\Modules\Accounting\Http\Controllers\AccountingPayrollController::class, 'disburse'])->whereNumber('id')->name('disburse')->middleware('permission:accounting.journal-entries.create');
    });

    // Financial Reports (التقارير المالية)
    Route::prefix('reports')->as('reports.')->middleware(\Modules\Accounting\Http\Middleware\DefaultToOpenFiscalYear::class)->group(function () {
        Route::get('general-ledger', [\Modules\Accounting\Http\Controllers\LedgerReportController::class, 'generalLedger'])->name('general-ledger')->middleware('permission:accounting.reports.general-ledger');
        Route::get('general-ledger/print', [\Modules\Accounting\Http\Controllers\LedgerReportController::class, 'printGeneralLedger'])->name('general-ledger.print')->middleware('permission:accounting.reports.print');
        Route::get('general-ledger/export', [\Modules\Accounting\Http\Controllers\LedgerReportController::class, 'exportGeneralLedger'])->name('general-ledger.export')->middleware('permission:accounting.reports.export');

        // Shared by the general ledger and the account statement
        Route::controller(\Modules\Accounting\Http\Controllers\LedgerReportController::class)
            ->middleware('permission:accounting.reports.general-ledger|accounting.reports.account-statement')
            ->group(function () {
                Route::get('ledger/parties', 'parties')->name('ledger.parties');
                Route::put('ledger/{report}/layout', 'saveLayout')->whereIn('report', array_keys(\Modules\Accounting\Services\ReportLayoutService::REPORTS))->name('ledger.layout.save');
                Route::delete('ledger/{report}/layout', 'resetLayout')->whereIn('report', array_keys(\Modules\Accounting\Services\ReportLayoutService::REPORTS))->name('ledger.layout.reset');
            });

        Route::get('trial-balance', [\Modules\Accounting\Http\Controllers\FinancialReportController::class, 'trialBalance'])->name('trial-balance')->middleware('permission:accounting.reports.trial-balance');
        Route::get('trial-balance/print', [\Modules\Accounting\Http\Controllers\FinancialReportController::class, 'printTrialBalance'])->name('trial-balance.print')->middleware('permission:accounting.reports.print');
        Route::get('trial-balance/export', [\Modules\Accounting\Http\Controllers\FinancialReportController::class, 'exportTrialBalance'])->name('trial-balance.export')->middleware('permission:accounting.reports.export');

        Route::get('income-statement', [\Modules\Accounting\Http\Controllers\FinancialReportController::class, 'incomeStatement'])->name('income-statement')->middleware('permission:accounting.reports.income-statement');
        Route::get('income-statement/print', [\Modules\Accounting\Http\Controllers\FinancialReportController::class, 'printIncomeStatement'])->name('income-statement.print')->middleware('permission:accounting.reports.print');
        Route::get('income-statement/export', [\Modules\Accounting\Http\Controllers\FinancialReportController::class, 'exportIncomeStatement'])->name('income-statement.export')->middleware('permission:accounting.reports.export');

        Route::get('balance-sheet', [\Modules\Accounting\Http\Controllers\FinancialReportController::class, 'balanceSheet'])->name('balance-sheet')->middleware('permission:accounting.reports.balance-sheet');
        Route::get('balance-sheet/print', [\Modules\Accounting\Http\Controllers\FinancialReportController::class, 'printBalanceSheet'])->name('balance-sheet.print')->middleware('permission:accounting.reports.print');
        Route::get('balance-sheet/export', [\Modules\Accounting\Http\Controllers\FinancialReportController::class, 'exportBalanceSheet'])->name('balance-sheet.export')->middleware('permission:accounting.reports.export');

        Route::get('account-statement', [\Modules\Accounting\Http\Controllers\LedgerReportController::class, 'accountStatement'])->name('account-statement')->middleware('permission:accounting.reports.account-statement');
        Route::get('account-statement/print', [\Modules\Accounting\Http\Controllers\LedgerReportController::class, 'printAccountStatement'])->name('account-statement.print')->middleware('permission:accounting.reports.print');
        Route::get('account-statement/export', [\Modules\Accounting\Http\Controllers\LedgerReportController::class, 'exportAccountStatement'])->name('account-statement.export')->middleware('permission:accounting.reports.export');

        Route::get('cash-flow', [\Modules\Accounting\Http\Controllers\FinancialReportController::class, 'cashFlow'])->name('cash-flow')->middleware('permission:accounting.reports.cash-flow');
        Route::get('cash-flow/print', [\Modules\Accounting\Http\Controllers\FinancialReportController::class, 'printCashFlow'])->name('cash-flow.print')->middleware('permission:accounting.reports.print');
        Route::get('cash-flow/export', [\Modules\Accounting\Http\Controllers\FinancialReportController::class, 'exportCashFlow'])->name('cash-flow.export')->middleware('permission:accounting.reports.export');

        // Journal Book (دفتر اليومية) — full entries with their lines, printable
        Route::get('journal-book', [\Modules\Accounting\Http\Controllers\FinancialReportController::class, 'journalBook'])->name('journal-book')->middleware('permission:accounting.reports.journal-book');
        Route::get('journal-book/print', [\Modules\Accounting\Http\Controllers\FinancialReportController::class, 'printJournalBook'])->name('journal-book.print')->middleware('permission:accounting.reports.print');
        Route::get('journal-book/export', [\Modules\Accounting\Http\Controllers\FinancialReportController::class, 'exportJournalBook'])->name('journal-book.export')->middleware('permission:accounting.reports.export');

        Route::get('cost-center-report', [\Modules\Accounting\Http\Controllers\FinancialReportController::class, 'costCenterReport'])->name('cost-center-report')->middleware('permission:accounting.reports.cost-center');
        Route::get('cost-center-report/print', [\Modules\Accounting\Http\Controllers\FinancialReportController::class, 'printCostCenterReport'])->name('cost-center-report.print')->middleware('permission:accounting.reports.print');
        Route::get('cost-center-report/export', [\Modules\Accounting\Http\Controllers\FinancialReportController::class, 'exportCostCenterReport'])->name('cost-center-report.export')->middleware('permission:accounting.reports.export');

        // Reports for the modules added on 2026-12-16 (fixed assets, purchases, deferred revenue)
        // تقارير الوحدات الجديدة: الأصول الثابتة، المشتريات والموردين، الإيرادات المتقدمة
        Route::get('fixed-asset-register', [\Modules\Accounting\Http\Controllers\NewReportsController::class, 'fixedAssetRegister'])->name('fixed-asset-register')->middleware('permission:accounting.reports.fixed-asset-register');
        Route::get('fixed-asset-register/print', [\Modules\Accounting\Http\Controllers\NewReportsController::class, 'printFixedAssetRegister'])->name('fixed-asset-register.print')->middleware('permission:accounting.reports.print');
        Route::get('fixed-asset-register/export', [\Modules\Accounting\Http\Controllers\NewReportsController::class, 'exportFixedAssetRegister'])->name('fixed-asset-register.export')->middleware('permission:accounting.reports.export');
        Route::get('depreciation-schedule', [\Modules\Accounting\Http\Controllers\DepreciationScheduleController::class, 'index'])->name('depreciation-schedule')->middleware('permission:accounting.reports.depreciation-schedule');
        Route::get('depreciation-schedule/data', [\Modules\Accounting\Http\Controllers\DepreciationScheduleController::class, 'data'])->name('depreciation-schedule.data')->middleware('permission:accounting.reports.depreciation-schedule');
        Route::get('depreciation-schedule/print', [\Modules\Accounting\Http\Controllers\DepreciationScheduleController::class, 'print'])->name('depreciation-schedule.print')->middleware('permission:accounting.reports.print');
        Route::get('depreciation-schedule/export', [\Modules\Accounting\Http\Controllers\DepreciationScheduleController::class, 'export'])->name('depreciation-schedule.export')->middleware('permission:accounting.reports.export');
        Route::get('purchases-payables', [\Modules\Accounting\Http\Controllers\NewReportsController::class, 'purchasesPayables'])->name('purchases-payables')->middleware('permission:accounting.reports.purchases-payables');
        Route::get('purchases-payables/print', [\Modules\Accounting\Http\Controllers\NewReportsController::class, 'printPurchasesPayables'])->name('purchases-payables.print')->middleware('permission:accounting.reports.print');
        Route::get('purchases-payables/export', [\Modules\Accounting\Http\Controllers\NewReportsController::class, 'exportPurchasesPayables'])->name('purchases-payables.export')->middleware('permission:accounting.reports.export');
        Route::get('suppliers-trial-balance', [\Modules\Accounting\Http\Controllers\NewReportsController::class, 'suppliersTrialBalance'])->name('suppliers-trial-balance')->middleware('permission:accounting.reports.suppliers-trial-balance');
        Route::get('suppliers-trial-balance/print', [\Modules\Accounting\Http\Controllers\NewReportsController::class, 'printSuppliersTrialBalance'])->name('suppliers-trial-balance.print')->middleware('permission:accounting.reports.print');
        Route::get('suppliers-trial-balance/{supplier}/statement', [\Modules\Accounting\Http\Controllers\NewReportsController::class, 'supplierStatement'])->whereNumber('supplier')->name('suppliers-trial-balance.statement')->middleware('permission:accounting.reports.suppliers-trial-balance');
        Route::get('suppliers-trial-balance/{supplier}/statement/print', [\Modules\Accounting\Http\Controllers\NewReportsController::class, 'printSupplierStatement'])->whereNumber('supplier')->name('suppliers-trial-balance.statement.print')->middleware('permission:accounting.reports.print');
        Route::get('suppliers-trial-balance/export', [\Modules\Accounting\Http\Controllers\NewReportsController::class, 'exportSuppliersTrialBalance'])->name('suppliers-trial-balance.export')->middleware('permission:accounting.reports.export');
        Route::get('deferred-revenue', [\Modules\Accounting\Http\Controllers\NewReportsController::class, 'deferredRevenue'])->name('deferred-revenue')->middleware('permission:accounting.reports.deferred-revenue');
        Route::get('deferred-revenue/print', [\Modules\Accounting\Http\Controllers\NewReportsController::class, 'printDeferredRevenue'])->name('deferred-revenue.print')->middleware('permission:accounting.reports.print');
        Route::get('deferred-revenue/export', [\Modules\Accounting\Http\Controllers\NewReportsController::class, 'exportDeferredRevenue'])->name('deferred-revenue.export')->middleware('permission:accounting.reports.export');

        // Student collection reports (read-only over the other system's tables)
        $studentReports = [
            'students-overdue' => ['overdue', 'printOverdue', 'exportOverdue'],
            'students-collections-by-fee' => ['collectionsByFeeType', 'printCollectionsByFeeType', 'exportCollectionsByFeeType'],
            'students-balances' => ['balances', 'printBalances', 'exportBalances'],
            'students-trial-balance' => ['trialBalance', 'printTrialBalance', 'exportTrialBalance'],
            'students-by-payment-method' => ['byPaymentMethod', 'printByPaymentMethod', 'exportByPaymentMethod'],
        ];

        foreach ($studentReports as $prefix => [$index, $print, $export]) {
            Route::get($prefix, [\Modules\Accounting\Http\Controllers\StudentReportsController::class, $index])
                ->name($prefix)->middleware('permission:accounting.reports.' . $prefix);
            Route::get($prefix . '/print', [\Modules\Accounting\Http\Controllers\StudentReportsController::class, $print])
                ->name($prefix . '.print')->middleware('permission:accounting.reports.print');
            Route::get($prefix . '/export', [\Modules\Accounting\Http\Controllers\StudentReportsController::class, $export])
                ->name($prefix . '.export')->middleware('permission:accounting.reports.export');
        }

        // Withdrawn students, and the approval of the withdrawal requests by finance
        Route::controller(\Modules\Accounting\Http\Controllers\WithdrawnStudentsController::class)->withoutMiddleware(\Modules\Accounting\Http\Middleware\DefaultToOpenFiscalYear::class)
            ->prefix('students-withdrawn')->middleware('permission:accounting.reports.students-withdrawn')->group(function () {
                Route::get('/', 'index')->name('students-withdrawn');
                Route::get('print', 'print')->name('students-withdrawn.print')->middleware('permission:accounting.reports.print');
                Route::get('export', 'export')->name('students-withdrawn.export')->middleware('permission:accounting.reports.export');
                Route::post('{id}/approve', 'approve')->whereNumber('id')->name('students-withdrawn.approve')->middleware('permission:accounting.reports.students-withdrawn.review');
                Route::post('{id}/reject', 'reject')->whereNumber('id')->name('students-withdrawn.reject')->middleware('permission:accounting.reports.students-withdrawn.review');
            });

        // Registration forms: fees, discounts, paid and remaining of each form
        Route::controller(\Modules\Accounting\Http\Controllers\RegistrationFormsReportController::class)->withoutMiddleware(\Modules\Accounting\Http\Middleware\DefaultToOpenFiscalYear::class)->group(function () {
            Route::get('registration-forms', 'index')->name('registration-forms')->middleware('permission:accounting.reports.registration-forms');
            Route::get('registration-forms/print', 'print')->name('registration-forms.print')->middleware(['permission:accounting.reports.registration-forms', 'permission:accounting.reports.print']);
            Route::get('registration-forms/export', 'export')->name('registration-forms.export')->middleware(['permission:accounting.reports.registration-forms', 'permission:accounting.reports.export']);
        });

        // Registration performance: students of each branch against its target
        Route::controller(\Modules\Accounting\Http\Controllers\RegistrationPerformanceController::class)->withoutMiddleware(\Modules\Accounting\Http\Middleware\DefaultToOpenFiscalYear::class)->group(function () {
            Route::get('registration-performance', 'index')->name('registration-performance')->middleware('permission:accounting.reports.registration-performance');
            Route::put('registration-performance', 'saveTargets')->name('registration-performance.targets')->middleware('permission:accounting.reports.registration-performance.targets');
        });

        // Management reports: aging, item card, manager dashboard (no tax anywhere)
        // تقارير إدارية: أعمار الديون، كارت الصنف وحركة المخزون، لوحة المدير
        Route::get('aging', [\Modules\Accounting\Http\Controllers\ManagementReportsController::class, 'aging'])->name('aging')->middleware('permission:accounting.reports.aging');
        Route::get('aging/print', [\Modules\Accounting\Http\Controllers\ManagementReportsController::class, 'printAging'])->name('aging.print')->middleware('permission:accounting.reports.print');
        Route::get('aging/export', [\Modules\Accounting\Http\Controllers\ManagementReportsController::class, 'exportAging'])->name('aging.export')->middleware('permission:accounting.reports.export');

        Route::get('item-card', [\Modules\Accounting\Http\Controllers\ManagementReportsController::class, 'itemCard'])->name('item-card')->middleware('permission:accounting.reports.item-card');
        Route::get('item-card/print', [\Modules\Accounting\Http\Controllers\ManagementReportsController::class, 'printItemCard'])->name('item-card.print')->middleware('permission:accounting.reports.print');
        Route::get('item-card/export', [\Modules\Accounting\Http\Controllers\ManagementReportsController::class, 'exportItemCard'])->name('item-card.export')->middleware('permission:accounting.reports.export');

        Route::get('manager-dashboard', [\Modules\Accounting\Http\Controllers\ManagementReportsController::class, 'managerDashboard'])->name('manager-dashboard')->middleware('permission:accounting.reports.manager-dashboard');
        Route::get('manager-dashboard/print', [\Modules\Accounting\Http\Controllers\ManagementReportsController::class, 'printManagerDashboard'])->name('manager-dashboard.print')->middleware('permission:accounting.reports.print');
        Route::get('manager-dashboard/export', [\Modules\Accounting\Http\Controllers\ManagementReportsController::class, 'exportManagerDashboard'])->name('manager-dashboard.export')->middleware('permission:accounting.reports.export');
    });

    // Accounting Audit Trail & Activity Log (سجل النشاط والرقابة المالية)
    Route::middleware('permission:accounting.audit-logs.view')->group(function () {
        Route::get('audit-logs/data', [\Modules\Accounting\Http\Controllers\AccountingAuditLogController::class, 'data'])->name('audit-logs.data');
        Route::get('audit-logs/{id}', [\Modules\Accounting\Http\Controllers\AccountingAuditLogController::class, 'show'])->name('audit-logs.show');
        Route::get('audit-logs', [\Modules\Accounting\Http\Controllers\AccountingAuditLogController::class, 'index'])->name('audit-logs.index');
    });

    // AI Financial Assistant & Smart Guide (المساعد المالي والمرشد الذكي)
    Route::prefix('ai-assistant')->as('ai-assistant.')->group(function () {
        Route::get('/', [\Modules\Accounting\Http\Controllers\FinancialAssistantController::class, 'index'])->name('index')->middleware('permission:accounting.ai-assistant.view');
        Route::get('screen-context', [\Modules\Accounting\Http\Controllers\FinancialAssistantController::class, 'screenContext'])->name('screen-context')->middleware('permission:accounting.ai-assistant.view');
        Route::post('ask', [\Modules\Accounting\Http\Controllers\FinancialAssistantController::class, 'ask'])->name('ask')->middleware('permission:accounting.ai-assistant.ask');
    });
});
