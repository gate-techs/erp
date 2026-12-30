<?php

namespace Modules\Accounting\Support;

/**
 * Texts of the vouchers. They are written as the old books wrote them, because the reports read from them
 * which fees a receipt paid (see StudentFeeDocument).
 */
final class VoucherText
{
    /** The old books have the parts of a text on one line, with this between them. */
    private const OLD_SEPARATOR = ' | ';

    private const NOTES = 'Notes: ';

    private const ON_ACCOUNT = ' on account of ';

    private const COMMISSION = 'Collection commission of ';

    private const SALES_INVOICE = '/against\s+Sales Invoice\s+(\S.*?)\s*$/mu';

    private const INVOICE = '/against\s+Purchase Invoice\s+(\S.*?)\s*$/mu';

    //--------------------------------------------------
    /** A text of the old books with each part on its own line, as the vouchers of these screens are written. */
    public static function inLines(?string $text): string
    {
        return str_replace(self::OLD_SEPARATOR, "\n", (string) $text);
    }

    //--------------------------------------------------
    public static function fees(float $amount, string $currency, string $document): string
    {
        return self::amount($amount, $currency) . " against Fees {$document}";
    }

    //--------------------------------------------------
    public static function invoice(float $amount, string $currency, string $number): string
    {
        return self::amount($amount, $currency) . " against Purchase Invoice {$number}";
    }

    //--------------------------------------------------
    public static function salesInvoice(float $amount, string $currency, string $number): string
    {
        return self::amount($amount, $currency) . " against Sales Invoice {$number}";
    }

    //--------------------------------------------------
    public static function onAccount(float $amount, string $currency, string $party): string
    {
        return self::amount($amount, $currency) . self::ON_ACCOUNT . $party;
    }

    //--------------------------------------------------
    public static function isOnAccount(?string $description): bool
    {
        return str_contains((string) $description, self::ON_ACCOUNT);
    }

    //--------------------------------------------------
    public static function commission(float $amount, string $currency, string $party): string
    {
        return self::COMMISSION . self::amount($amount, $currency) . " received from {$party}";
    }

    //--------------------------------------------------
    public static function isCommission(?string $description): bool
    {
        return str_starts_with((string) $description, self::COMMISSION);
    }

    //--------------------------------------------------
    /** @param string[] $lines what the voucher paid */
    public static function narration(bool $isReceipt, float $amount, string $currency, string $party, ?string $reference, string $date, array $lines, ?string $notes): string
    {
        return implode("\n", array_filter([
            self::amount($amount, $currency) . ($isReceipt ? ' received from ' : ' paid to ') . $party,
            $reference ? "Transaction reference no {$reference} dated {$date}" : null,
            ...$lines,
            $notes ? self::NOTES . $notes : null,
        ]));
    }

    //--------------------------------------------------
    public static function notesOf(?string $narration): ?string
    {
        $start = strpos((string) $narration, "\n" . self::NOTES);

        return $start === false ? null : substr($narration, $start + 1 + strlen(self::NOTES));
    }

    //--------------------------------------------------
    /** The fees or the purchase invoice a line paid. */
    public static function documentOf(?string $description): ?string
    {
        return StudentFeeDocument::paidBy($description) ?? self::invoiceOf($description);
    }

    //--------------------------------------------------
    public static function invoiceOf(?string $description): ?string
    {
        return preg_match(self::INVOICE, self::inLines($description), $match) ? $match[1] : null;
    }

    //--------------------------------------------------
    public static function salesInvoiceOf(?string $description): ?string
    {
        return preg_match(self::SALES_INVOICE, self::inLines($description), $match) ? $match[1] : null;
    }

    //--------------------------------------------------
    private static function amount(float $amount, string $currency): string
    {
        return "Amount {$currency} " . number_format($amount, 3, '.', '');
    }
}
