<?php

namespace Modules\Accounting\Support;

/**
 * Reads the fee documents named in the books: a fee entry has the document as its
 * reference ("S00111-School Trips-2026-2027-00001"), and a receipt names the document
 * it paid in its text ("Amount KWD 50 against Fees S00111-School Trips-2026-2027-00001").
 */
final class StudentFeeDocument
{
    private const PAID_DOCUMENT = '/(?:against|مقابل)\s+(?:Fees|Sales Invoice)\s+(\S.*?)\s*$/mu';

    /** The first pattern found in the document's name gives its type. */
    private const TYPES = [
        '/-School\s+(?:Expenses|Tuition)/i' => 'Tuition and registration fees',
        '/-School\s+Registration/i' => 'Registration fees',
        '/-School\s+Trips/i' => 'Trips',
        '/-School\s+Camps/i' => 'Camps',
        '/-School\s+Activity/i' => 'Activities',
        '/^EDU-FEE-/i' => 'School fees (old documents)',
        '/^(?:ACC-)?SINV-/i' => 'Sales invoices',
        '/^ACC-/i' => 'Journal entries',
    ];

    //--------------------------------------------------
    public static function paidBy(?string $receiptText): ?string
    {
        return preg_match(self::PAID_DOCUMENT, VoucherText::inLines($receiptText), $match) ? $match[1] : null;
    }

    //--------------------------------------------------
    /**
     * Documents a receipt paid. A receipt of several documents names the amount of each one;
     * the whole credit belongs to the document when there is only one.
     *
     * @return array<string, float> document => amount
     */
    public static function amountsPaid(?string $description, ?string $narration, float $credit): array
    {
        // Paid with no document, in a receipt that also paid documents
        if (VoucherText::isOnAccount($description)) {
            return [];
        }

        $text = VoucherText::inLines(self::paidBy($description) ? $description : $narration);
        preg_match_all(self::PAID_DOCUMENT, $text, $documents);

        if (count(array_unique($documents[1])) < 2) {
            return $documents[1] ? [$documents[1][0] => $credit] : [];
        }

        $amounts = [];
        preg_match_all('/([\d,]+(?:\.\d+)?)\s+' . substr(self::PAID_DOCUMENT, 1), $text, $parts, PREG_SET_ORDER);
        foreach ($parts as [, $amount, $document]) {
            $amounts[$document] = ($amounts[$document] ?? 0.0) + (float) str_replace(',', '', $amount);
        }

        return $amounts;
    }

    //--------------------------------------------------
    /**
     * Documents a line of the students' receivable paid, or gives back when it reverses a receipt.
     *
     * @return array<string, float> document => amount
     */
    public static function netPaid(object $line): array
    {
        if ($line->credit > 0) {
            return self::amountsPaid($line->description, $line->narration, (float) $line->credit);
        }

        return $line->is_reversal
            ? array_map(fn (float $amount) => -$amount, self::amountsPaid($line->description, $line->narration, (float) $line->debit))
            : [];
    }

    //--------------------------------------------------
    /** Academic year of a registration or tuition document. Trips, camps and activities are not school fees. */
    public static function schoolYear(?string $document): ?string
    {
        return preg_match('/-School\s+(?:Expenses|Tuition|Registration)-(\d{4}-\d{4})/i', (string) $document, $match) ? $match[1] : null;
    }

    //--------------------------------------------------
    /** Code of the student a document belongs to. */
    public static function studentCode(?string $document): ?string
    {
        return preg_match('/^(S\d+)-/', (string) $document, $match) ? $match[1] : null;
    }

    //--------------------------------------------------
    public static function type(?string $document): string
    {
        foreach (self::TYPES as $pattern => $type) {
            if (preg_match($pattern, (string) $document)) {
                return __($type);
            }
        }

        return __('Fee type not recorded');
    }
}
