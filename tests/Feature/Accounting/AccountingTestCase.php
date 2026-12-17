<?php

namespace Tests\Feature\Accounting;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Accounting\Enums\AccountType;
use Modules\Accounting\Enums\JournalEntryStatus;
use Modules\Accounting\Enums\JournalEntryType;
use Modules\Accounting\Enums\JournalType;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\CashAccount;
use Modules\Accounting\Models\CostCenter;
use Modules\Accounting\Models\Entity;
use Modules\Accounting\Models\FiscalYear;
use Modules\Accounting\Models\Journal;
use Modules\Accounting\Models\JournalEntry;
use Tests\TestCase;

/**
 * Shared fixtures for the accounting module test suite.
 *
 * The chart of accounts mirrors the production codes used by
 * resources/data/standard_chart_of_accounts.php so the report logic
 * (which classifies accounts by code prefix) is exercised realistically.
 */
abstract class AccountingTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Entity $entity;
    protected FiscalYear $fiscalYear;
    protected Journal $journal;

    /** @var array<string, Account> */
    protected array $accounts = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'name' => 'مدير النظام',
            'username' => 'admin-' . uniqid(),
            'email' => 'admin-' . uniqid() . '@example.com',
            'password' => 'password',
            'is_active' => true,
        ]);

        $this->actingAs($this->user);

        $this->entity = Entity::create([
            'code' => 'ENT-TEST',
            'type' => 'nursery',
            'currency' => 'KWD',
            'status' => 'active',
            'created_by' => $this->user->id,
        ]);
        $this->entity->translateOrNew('ar')->name = 'الكيان التجريبي';
        $this->entity->translateOrNew('en')->name = 'Test Entity';
        $this->entity->save();

        $this->fiscalYear = FiscalYear::create([
            'entity_id' => $this->entity->id,
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'status' => 'open',
            'created_by' => $this->user->id,
        ]);

        $this->journal = Journal::create([
            'entity_id' => $this->entity->id,
            'code' => 'GJ',
            'type' => JournalType::GENERAL,
            'currency' => 'KWD',
            'sequence_prefix' => 'JV/%Y/',
            'sequence_number_next' => 1,
            'allow_manual_entries' => true,
            'is_active' => true,
            'created_by' => $this->user->id,
        ]);
        $this->journal->translateOrNew('ar')->name = 'قيد اليومية العام';
        $this->journal->translateOrNew('en')->name = 'General Journal';
        $this->journal->save();

        $this->accounts = [
            'cash'      => $this->makeAccount('11010101', AccountType::ASSET, 'نقدية بالصندوق', true),
            'bank'      => $this->makeAccount('1101020101', AccountType::ASSET, 'بنك بوبيان', true),
            'ar'        => $this->makeAccount('11040101', AccountType::ASSET, 'ذمم مدينة - طلاب'),
            'ap'        => $this->makeAccount('21010101', AccountType::LIABILITY, 'دائنون - موردون'),
            'capital'   => $this->makeAccount('31010101', AccountType::EQUITY, 'رأس المال'),
            'retained'  => $this->makeAccount('33010101', AccountType::EQUITY, 'الأرباح المحتجزة'),
            'revenue'   => $this->makeAccount('41010101', AccountType::INCOME, 'إيرادات أكاديمية'),
            'expense'   => $this->makeAccount('52010101', AccountType::EXPENSE, 'مصاريف إدارية'),
            'fixed'     => $this->makeAccount('12010101', AccountType::ASSET, 'أثاث ومعدات'),
            'inventory' => $this->makeAccount('11080101', AccountType::ASSET, 'مخزون'),
        ];
    }

    protected function makeAccount(string $code, AccountType $type, string $nameAr, bool $reconcile = false): Account
    {
        $account = Account::create([
            'entity_id' => $this->entity->id,
            'code' => $code,
            'account_type' => $type,
            'normal_balance' => $type->normalBalance(),
            'level' => 4,
            'is_group' => false,
            'allow_posting' => true,
            'reconcile' => $reconcile,
            'is_active' => true,
            'is_deprecated' => false,
            'created_by' => $this->user->id,
        ]);
        $account->translateOrNew('ar')->name = $nameAr;
        $account->translateOrNew('en')->name = $nameAr;
        $account->save();

        return $account;
    }

    protected function makeCashAccount(Account $account, string $code = 'CASH-01'): CashAccount
    {
        $cash = CashAccount::create([
            'entity_id' => $this->entity->id,
            'account_id' => $account->id,
            'journal_id' => $this->journal->id,
            'type' => 'bank',
            'code' => $code,
            'bank_name' => 'بنك بوبيان',
            'currency' => 'KWD',
            'opening_balance' => 0,
            'current_balance' => 0,
            'is_active' => true,
            'created_by' => $this->user->id,
        ]);
        $cash->translateOrNew('ar')->name = 'حساب بنكي';
        $cash->translateOrNew('en')->name = 'Bank Account';
        $cash->save();

        return $cash;
    }

    protected function makeCostCenter(string $code = 'CC-01'): CostCenter
    {
        $cc = CostCenter::create([
            'entity_id' => $this->entity->id,
            'code' => $code,
            'type' => 'cost',
            'status' => 'active',
            'created_by' => $this->user->id,
        ]);
        $cc->translateOrNew('ar')->name = 'مركز تكلفة';
        $cc->translateOrNew('en')->name = 'Cost Center';
        $cc->save();

        return $cc;
    }

    /**
     * Build entry data in the shape JournalEntryService::create() expects.
     */
    protected function entryPayload(array $lines, array $overrides = []): array
    {
        return array_merge([
            'entity_id' => $this->entity->id,
            'journal_id' => $this->journal->id,
            'entry_date' => '2026-03-01',
            'narration' => 'قيد اختبار',
            'currency' => 'KWD',
        ], $overrides, ['lines' => $lines]);
    }

    protected function debit(Account $account, float $amount, array $extra = []): array
    {
        return array_merge([
            'account_id' => $account->id,
            'debit' => $amount,
            'credit' => 0,
            'description' => 'سطر مدين',
        ], $extra);
    }

    protected function credit(Account $account, float $amount, array $extra = []): array
    {
        return array_merge([
            'account_id' => $account->id,
            'credit' => $amount,
            'debit' => 0,
            'description' => 'سطر دائن',
        ], $extra);
    }

    /**
     * Create + post a balanced two-line entry straight through the service.
     */
    protected function postedEntry(Account $debitAccount, Account $creditAccount, float $amount, string $date = '2026-03-01', array $overrides = []): JournalEntry
    {
        $service = app(\Modules\Accounting\Services\JournalEntryService::class);
        $entry = $service->create(
            $this->entryPayload([$this->debit($debitAccount, $amount), $this->credit($creditAccount, $amount)], array_merge(['entry_date' => $date], $overrides)),
            [$this->debit($debitAccount, $amount), $this->credit($creditAccount, $amount)],
            $this->user->id
        );

        return $service->post($entry->id, $this->user->id);
    }
}
