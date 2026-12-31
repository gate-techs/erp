<?php

namespace Modules\Accounting\Providers;

use Modules\Accounting\Repositories\AccountRepository;
use Modules\Accounting\Repositories\Contracts\AccountRepositoryInterface;
use Modules\Accounting\Repositories\Contracts\EntityRepositoryInterface;
use Modules\Accounting\Repositories\Contracts\FiscalYearRepositoryInterface;
use Modules\Accounting\Repositories\Contracts\LockDateRepositoryInterface;
use Modules\Accounting\Repositories\Contracts\JournalRepositoryInterface;
use Modules\Accounting\Repositories\EntityRepository;
use Modules\Accounting\Repositories\FiscalYearRepository;
use Modules\Accounting\Repositories\LockDateRepository;
use Modules\Accounting\Repositories\JournalRepository;
use Illuminate\Support\Facades\View;
use Modules\Accounting\Models\FiscalYear;
use Nwidart\Modules\Support\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;

class AccountingServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Accounting';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'accounting';

    /**
     * Command classes to register.
     *
     * @var string[]
     */
    protected array $commands = [
        \Modules\Accounting\Console\WithdrawApprovedStudentsCommand::class,
        \Modules\Accounting\Console\RecognizeDeferredRevenuesCommand::class,
        \Modules\Accounting\Console\DepreciateFixedAssetsCommand::class,
        \Modules\Accounting\Console\PostStudentBillingCommand::class,
        \Modules\Accounting\Console\PostRecurringEntriesCommand::class,
        \Modules\Accounting\Console\AmortizePrepaidExpensesCommand::class,
    ];

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    /**
     * Define module schedules.
     *
     * @param $schedule
     */
    protected function configureSchedules(Schedule $schedule): void
    {
        $schedule->command('accounting:withdraw-approved-students')->dailyAt('00:05');
        $schedule->command('accounting:recognize-deferred-revenues')->dailyAt('01:00');
        $schedule->command('accounting:depreciate-fixed-assets')->dailyAt('01:30');
        $schedule->command('accounting:amortize-prepaid-expenses')->dailyAt('01:15')->withoutOverlapping();

        // Student / parent collections: a short sweep so a payment recorded in
        // the other system reaches the books within minutes. Every movement is
        // guarded by its unique source reference, so re-running is harmless.
        $schedule->command('accounting:post-student-billing')
            ->everyTenMinutes()
            ->withoutOverlapping();

        // Recurring templates (rent, subscriptions, accruals): once a day is
        // enough, and each period is guarded by its unique source reference.
        $schedule->command('accounting:post-recurring-entries')
            ->dailyAt('00:30')
            ->withoutOverlapping();
    }

    //--------------------------------------------------
    public function register(): void
    {
        parent::register();

        $this->app->bind(AccountRepositoryInterface::class, AccountRepository::class);
        $this->app->bind(EntityRepositoryInterface::class, EntityRepository::class);
        $this->app->bind(FiscalYearRepositoryInterface::class, FiscalYearRepository::class);
        $this->app->bind(LockDateRepositoryInterface::class, LockDateRepository::class);
        $this->app->bind(
            \Modules\Accounting\Repositories\Contracts\CostCenterRepositoryInterface::class,
            \Modules\Accounting\Repositories\CostCenterRepository::class
        );
        $this->app->bind(JournalRepositoryInterface::class, JournalRepository::class);
        $this->app->bind(
            \Modules\Accounting\Repositories\Contracts\JournalEntryRepositoryInterface::class,
            \Modules\Accounting\Repositories\JournalEntryRepository::class
        );
        $this->app->bind(
            \Modules\Accounting\Repositories\Contracts\FinancialReportRepositoryInterface::class,
            \Modules\Accounting\Repositories\FinancialReportRepository::class
        );
        $this->app->bind(
            \Modules\Accounting\Repositories\Contracts\CashAccountRepositoryInterface::class,
            \Modules\Accounting\Repositories\CashAccountRepository::class
        );
        $this->app->bind(
            \Modules\Accounting\Repositories\Contracts\OpeningBalanceRepositoryInterface::class,
            \Modules\Accounting\Repositories\OpeningBalanceRepository::class
        );
        $this->app->bind(
            \Modules\Accounting\Repositories\Contracts\BankReconciliationRepositoryInterface::class,
            \Modules\Accounting\Repositories\BankReconciliationRepository::class
        );
        $this->app->bind(
            \Modules\Accounting\Repositories\Contracts\PaymentMatchingRepositoryInterface::class,
            \Modules\Accounting\Repositories\PaymentMatchingRepository::class
        );
        $this->app->bind(
            \Modules\Accounting\Repositories\Contracts\AccountingDashboardRepositoryInterface::class,
            \Modules\Accounting\Repositories\AccountingDashboardRepository::class
        );
        $this->app->bind(
            \Modules\Accounting\Repositories\Contracts\AccountingAuditLogRepositoryInterface::class,
            \Modules\Accounting\Repositories\AccountingAuditLogRepository::class
        );
        $this->app->bind(
            \Modules\Accounting\Repositories\Contracts\FixedAssetRepositoryInterface::class,
            \Modules\Accounting\Repositories\FixedAssetRepository::class
        );
        $this->app->bind(
            \Modules\Accounting\Repositories\Contracts\AssetCategoryRepositoryInterface::class,
            \Modules\Accounting\Repositories\AssetCategoryRepository::class
        );
        $this->app->bind(
            \Modules\Accounting\Repositories\Contracts\DepreciationScheduleRepositoryInterface::class,
            \Modules\Accounting\Repositories\DepreciationScheduleRepository::class
        );
        $this->app->bind(
            \Modules\Accounting\Repositories\Contracts\StudentLedgerRepositoryInterface::class,
            \Modules\Accounting\Repositories\StudentLedgerRepository::class
        );
        $this->app->bind(
            \Modules\Accounting\Repositories\Contracts\LedgerReportRepositoryInterface::class,
            \Modules\Accounting\Repositories\LedgerReportRepository::class
        );
        $this->app->bind(
            \Modules\Accounting\Repositories\Contracts\ReportLayoutRepositoryInterface::class,
            \Modules\Accounting\Repositories\ReportLayoutRepository::class
        );
        $this->app->bind(
            \Modules\Accounting\Repositories\Contracts\StatementRepositoryInterface::class,
            \Modules\Accounting\Repositories\StatementRepository::class
        );
        $this->app->bind(
            \Modules\Accounting\Repositories\Contracts\AgingRepositoryInterface::class,
            \Modules\Accounting\Repositories\AgingRepository::class
        );
        $this->app->bind(
            \Modules\Accounting\Repositories\Contracts\VoucherRepositoryInterface::class,
            \Modules\Accounting\Repositories\VoucherRepository::class
        );
        $this->app->bind(
            \Modules\Accounting\Repositories\Contracts\VoucherFeeRepositoryInterface::class,
            \Modules\Accounting\Repositories\VoucherFeeRepository::class
        );
        $this->app->bind(
            \Modules\Accounting\Repositories\Contracts\RegistrationFormRepositoryInterface::class,
            \Modules\Accounting\Repositories\RegistrationFormRepository::class
        );
        $this->app->bind(
            \Modules\Accounting\Repositories\Contracts\RegistrationPerformanceRepositoryInterface::class,
            \Modules\Accounting\Repositories\RegistrationPerformanceRepository::class
        );
        $this->app->bind(
            \Modules\Accounting\Repositories\Contracts\WithdrawnStudentsRepositoryInterface::class,
            \Modules\Accounting\Repositories\WithdrawnStudentsRepository::class
        );
        $this->app->bind(
            \Modules\Accounting\Repositories\Contracts\PostingRuleRepositoryInterface::class,
            \Modules\Accounting\Repositories\PostingRuleRepository::class
        );
    }

    //--------------------------------------------------
    public function boot(): void
    {
        parent::boot();

        $this->loadJsonTranslationsFrom(__DIR__ . '/../../lang');

        $fiscalYears = null; // read once, however many views the page renders

        View::composer(['accounting::journal-entries.index', 'accounting::reports.*'], function ($view) use (&$fiscalYears) {
            if (! array_key_exists('fiscalYears', $view->getData())) {
                $view->with(
                    'fiscalYears',
                    $fiscalYears ??= FiscalYear::with('translations')->orderByDesc('start_date')->get()
                );
            }
        });
    }
}
