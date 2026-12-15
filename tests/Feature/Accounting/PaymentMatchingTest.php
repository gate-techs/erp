<?php

namespace Tests\Feature\Accounting;

use Illuminate\Validation\ValidationException;
use Modules\Accounting\Models\JournalEntryLine;
use Modules\Accounting\Models\PaymentMatching;
use Modules\Accounting\Services\JournalEntryService;
use Modules\Accounting\Services\PaymentMatchingService;

class PaymentMatchingTest extends AccountingTestCase
{
    protected function service(): PaymentMatchingService
    {
        return app(PaymentMatchingService::class);
    }

    protected function postPair($debit, $credit, float $amount, string $date): void
    {
        $service = app(JournalEntryService::class);
        $lines = [$this->debit($debit, $amount), $this->credit($credit, $amount)];
        $entry = $service->create($this->entryPayload($lines, ['entry_date' => $date]), $lines, $this->user->id);
        $service->post($entry->id, $this->user->id);
    }

    protected function seedReceivableAndPayment(): array
    {
        $this->postPair($this->accounts['ar'], $this->accounts['revenue'], 1000, '2026-03-01');
        $this->postPair($this->accounts['bank'], $this->accounts['ar'], 400, '2026-03-10');

        $debitLine = JournalEntryLine::where('account_id', $this->accounts['ar']->id)->where('debit', '>', 0)->firstOrFail();
        $creditLine = JournalEntryLine::where('account_id', $this->accounts['ar']->id)->where('credit', '>', 0)->firstOrFail();

        return [$debitLine, $creditLine];
    }

    public function test_unmatched_lines_are_listed_per_account(): void
    {
        [$debitLine, $creditLine] = $this->seedReceivableAndPayment();

        $data = $this->service()->getUnmatchedLines($this->entity->id, $this->accounts['ar']->id);

        $this->assertCount(1, $data['debitLines']);
        $this->assertCount(1, $data['creditLines']);
        $this->assertSame($debitLine->id, $data['debitLines'][0]->id);
        $this->assertSame($creditLine->id, $data['creditLines'][0]->id);
    }

    public function test_a_payment_can_be_matched_against_its_invoice(): void
    {
        [$debitLine, $creditLine] = $this->seedReceivableAndPayment();

        $matching = $this->service()->match($this->entity->id, $debitLine->id, $creditLine->id, 400, 'تحصيل جزئي');

        $this->assertEqualsWithDelta(400.0, (float) $matching->matched_amount, 0.0001);
        $this->assertSame($this->user->id, $matching->matched_by);
    }

    public function test_matching_more_than_the_remaining_credit_is_refused(): void
    {
        [$debitLine, $creditLine] = $this->seedReceivableAndPayment();

        $this->expectException(ValidationException::class);
        $this->service()->match($this->entity->id, $debitLine->id, $creditLine->id, 500);
    }

    public function test_matching_more_than_the_remaining_debit_is_refused(): void
    {
        [$debitLine, $creditLine] = $this->seedReceivableAndPayment();

        $this->expectException(ValidationException::class);
        $this->service()->match($this->entity->id, $debitLine->id, $creditLine->id, 1200);
    }

    public function test_partial_matching_accumulates_until_the_line_is_settled(): void
    {
        [$debitLine, $creditLine] = $this->seedReceivableAndPayment();
        $this->postPair($this->accounts['bank'], $this->accounts['ar'], 600, '2026-03-20');
        $secondCredit = JournalEntryLine::where('account_id', $this->accounts['ar']->id)
            ->where('credit', '>', 0)->where('id', '!=', $creditLine->id)->firstOrFail();

        $this->service()->match($this->entity->id, $debitLine->id, $creditLine->id, 400);
        $this->service()->match($this->entity->id, $debitLine->id, $secondCredit->id, 600);

        $total = PaymentMatching::where('debit_line_id', $debitLine->id)->sum('matched_amount');
        $this->assertEqualsWithDelta(1000.0, (float) $total, 0.0001);

        $this->expectException(ValidationException::class);
        $this->service()->match($this->entity->id, $debitLine->id, $secondCredit->id, 1);
    }

    public function test_a_matching_can_be_undone(): void
    {
        [$debitLine, $creditLine] = $this->seedReceivableAndPayment();
        $matching = $this->service()->match($this->entity->id, $debitLine->id, $creditLine->id, 400);

        $this->assertTrue($this->service()->unmatch($matching->id));
        $this->assertSame(0, PaymentMatching::where('debit_line_id', $debitLine->id)->count());
    }

    public function test_matching_zero_is_refused(): void
    {
        [$debitLine, $creditLine] = $this->seedReceivableAndPayment();

        $this->expectException(ValidationException::class);
        $this->service()->match($this->entity->id, $debitLine->id, $creditLine->id, 0);
    }

    public function test_a_line_cannot_be_matched_against_itself(): void
    {
        [$debitLine, $creditLine] = $this->seedReceivableAndPayment();

        $this->expectException(ValidationException::class);
        $this->service()->match($this->entity->id, $debitLine->id, $debitLine->id, 100);
    }
}
