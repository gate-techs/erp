<?php

namespace Tests\Feature\Accounting;

use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Modules\Accounting\Mail\FinancialActionMail;
use Modules\Accounting\Services\BankReconciliationService;
use Modules\Accounting\Services\JournalEntryService;
use Modules\Accounting\Services\PaymentMatchingService;
use Spatie\Permission\Models\Role;

/**
 * Every financial action must email the user whose role is محاسب.
 */
class FinancialActionEmailTest extends AccountingTestCase
{
    protected function makeAccountant(string $name, string $email, bool $active = true): User
    {
        $role = Role::findOrCreate('محاسب', 'web');

        $user = User::create([
            'name' => $name,
            'username' => 'acc-' . uniqid(),
            'email' => $email,
            'password' => 'password',
            'is_active' => $active,
            'email_verified_at' => now(),
        ]);
        $user->assignRole($role);

        return $user;
    }

    protected function makeOtherUser(string $email): User
    {
        return User::create([
            'name' => 'موظف',
            'username' => 'usr-' . uniqid(),
            'email' => $email,
            'password' => 'password',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    protected function createEntry(): \Modules\Accounting\Models\JournalEntry
    {
        $service = app(JournalEntryService::class);
        $lines = [$this->debit($this->accounts['cash'], 1500), $this->credit($this->accounts['revenue'], 1500)];

        return $service->create($this->entryPayload($lines), $lines, $this->user->id);
    }

    //==================================================================

    public function test_creating_a_journal_entry_emails_every_accountant_and_nobody_else(): void
    {
        Mail::fake();
        $first = $this->makeAccountant('محاسب أول', 'acc1@example.com');
        $second = $this->makeAccountant('محاسب ثاني', 'acc2@example.com');
        $this->makeOtherUser('other@example.com');

        $entry = $this->createEntry();

        Mail::assertSent(FinancialActionMail::class, 2);
        Mail::assertSent(FinancialActionMail::class, fn ($mail) => $mail->hasTo('acc1@example.com'));
        Mail::assertSent(FinancialActionMail::class, fn ($mail) => $mail->hasTo('acc2@example.com'));
        Mail::assertNotSent(FinancialActionMail::class, fn ($mail) => $mail->hasTo('other@example.com'));

        Mail::assertSent(FinancialActionMail::class, function (FinancialActionMail $mail) use ($entry) {
            return str_contains($mail->subjectLine, $entry->entry_number);
        });
    }

    public function test_posting_an_entry_sends_the_posting_notification(): void
    {
        $this->makeAccountant('محاسب', 'acc@example.com');
        Mail::fake();

        $entry = $this->createEntry();
        app(JournalEntryService::class)->post($entry->id, $this->user->id);

        Mail::assertSent(FinancialActionMail::class, function (FinancialActionMail $mail) {
            return str_contains($mail->subjectLine, 'ترحيل قيد يومية');
        });
    }

    public function test_reversing_an_entry_sends_the_reversal_notification_with_the_original_number(): void
    {
        $this->makeAccountant('محاسب', 'acc@example.com');
        $entry = $this->createEntry();
        app(JournalEntryService::class)->post($entry->id, $this->user->id);

        Mail::fake();
        app(JournalEntryService::class)->reverse($entry->id, ['entry_date' => '2026-04-05', 'reason' => 'خطأ في المبلغ'], $this->user->id);

        Mail::assertSent(FinancialActionMail::class, function (FinancialActionMail $mail) use ($entry) {
            $values = array_column($mail->rows, 'value');

            return str_contains($mail->subjectLine, 'عكس قيد يومية')
                && in_array($entry->entry_number, $values, true);
        });
    }

    public function test_cancelling_and_deleting_a_draft_also_notify_the_accountant(): void
    {
        $this->makeAccountant('محاسب', 'acc@example.com');
        $service = app(JournalEntryService::class);

        $cancelled = $this->createEntry();
        Mail::fake();
        $service->cancel($cancelled->id, $this->user->id);
        Mail::assertSent(FinancialActionMail::class, fn (FinancialActionMail $mail) => str_contains($mail->subjectLine, 'إلغاء قيد يومية'));

        $deleted = $this->createEntry();
        Mail::fake();
        $service->delete($deleted->id);
        Mail::assertSent(FinancialActionMail::class, fn (FinancialActionMail $mail) => str_contains($mail->subjectLine, 'حذف قيد يومية'));
    }

    public function test_completing_a_bank_reconciliation_notifies_the_accountant(): void
    {
        $this->makeAccountant('محاسب', 'acc@example.com');
        $cash = $this->makeCashAccount($this->accounts['bank']);

        $journalService = app(JournalEntryService::class);
        $lines = [$this->debit($this->accounts['bank'], 900), $this->credit($this->accounts['revenue'], 900)];
        $entry = $journalService->create($this->entryPayload($lines, ['entry_date' => '2026-03-01']), $lines, $this->user->id);
        $journalService->post($entry->id, $this->user->id);

        $reconciliationService = app(BankReconciliationService::class);
        $workspace = $reconciliationService->getWorkspaceData($cash->id, '2026-03-31', 900);
        $items = $workspace['unreconciledLines']->map(fn ($line) => [
            'journal_entry_line_id' => $line->id,
            'transaction_date' => '2026-03-01',
            'debit' => (float) $line->debit,
            'credit' => (float) $line->credit,
        ])->all();

        Mail::fake();
        $reconciliationService->saveReconciliation([
            'cash_account_id' => $cash->id,
            'statement_date' => '2026-03-31',
            'statement_balance' => 900,
            'items' => $items,
        ], true);

        Mail::assertSent(FinancialActionMail::class, fn (FinancialActionMail $mail) => str_contains($mail->subjectLine, 'إتمام تسوية بنكية'));
    }

    public function test_matching_a_payment_notifies_the_accountant(): void
    {
        $this->makeAccountant('محاسب', 'acc@example.com');

        $journalService = app(JournalEntryService::class);
        $invoice = [$this->debit($this->accounts['ar'], 700), $this->credit($this->accounts['revenue'], 700)];
        $invoiceEntry = $journalService->create($this->entryPayload($invoice, ['entry_date' => '2026-03-01']), $invoice, $this->user->id);
        $journalService->post($invoiceEntry->id, $this->user->id);

        $payment = [$this->debit($this->accounts['bank'], 700), $this->credit($this->accounts['ar'], 700)];
        $paymentEntry = $journalService->create($this->entryPayload($payment, ['entry_date' => '2026-03-05']), $payment, $this->user->id);
        $journalService->post($paymentEntry->id, $this->user->id);

        $debitLine = \Modules\Accounting\Models\JournalEntryLine::where('account_id', $this->accounts['ar']->id)->where('debit', '>', 0)->firstOrFail();
        $creditLine = \Modules\Accounting\Models\JournalEntryLine::where('account_id', $this->accounts['ar']->id)->where('credit', '>', 0)->firstOrFail();

        Mail::fake();
        app(PaymentMatchingService::class)->match($this->entity->id, $debitLine->id, $creditLine->id, 700, 'سداد');

        Mail::assertSent(FinancialActionMail::class, fn (FinancialActionMail $mail) => str_contains($mail->subjectLine, 'مطابقة دفعة مالية'));
    }

    public function test_an_inactive_accountant_does_not_receive_the_notification(): void
    {
        Mail::fake();
        $this->makeAccountant('محاسب موقوف', 'inactive@example.com', false);

        $this->createEntry();

        Mail::assertNothingSent();
    }

    public function test_no_accountant_role_means_no_email_and_no_error(): void
    {
        Mail::fake();
        $this->makeOtherUser('other@example.com');

        $entry = $this->createEntry();

        $this->assertNotNull($entry->id);
        Mail::assertNothingSent();
    }

    public function test_notifications_can_be_switched_off_from_config(): void
    {
        $this->makeAccountant('محاسب', 'acc@example.com');
        Mail::fake();
        config(['accounting.financial_notifications.enabled' => false]);

        $this->createEntry();

        Mail::assertNothingSent();
    }

    public function test_extra_addresses_from_config_also_receive_the_notification(): void
    {
        Mail::fake();
        config(['accounting.financial_notifications.extra_emails' => ['finance@example.com', 'bad-address', 'acc1@example.com']]);
        $this->makeAccountant('محاسب', 'acc1@example.com');

        $this->createEntry();

        // one for the accountant + one for the extra address, no duplicate, invalid skipped
        Mail::assertSent(FinancialActionMail::class, 2);
        Mail::assertSent(FinancialActionMail::class, fn (FinancialActionMail $mail) => $mail->hasTo('finance@example.com'));
    }

    public function test_an_extra_address_alone_is_enough_to_send(): void
    {
        Mail::fake();
        config(['accounting.financial_notifications.extra_emails' => ['finance@example.com']]);

        $this->createEntry();

        Mail::assertSent(FinancialActionMail::class, fn (FinancialActionMail $mail) => $mail->hasTo('finance@example.com'));
    }

    public function test_the_recipients_helper_returns_only_active_accountants(): void
    {
        $active = $this->makeAccountant('محاسب', 'acc@example.com');
        $this->makeAccountant('محاسب موقوف', 'inactive@example.com', false);
        $this->makeOtherUser('other@example.com');

        $recipients = app(\Modules\Accounting\Services\FinancialActionNotifier::class)->recipients();

        $this->assertCount(1, $recipients);
        $this->assertSame($active->id, $recipients->first()->id);
    }
}
