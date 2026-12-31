<?php

namespace Modules\Accounting\Support;

/**
 * Columns of the ledger reports, in the order a user who never arranged them sees.
 */
class LedgerColumns
{
    public const AMOUNTS = ['debit', 'credit', 'balance'];

    /** Column => its least width on the screen, chosen so the balance fits beside a common set of columns. */
    private const WIDTHS = [
        'date' => 85,
        'entry' => 105,
        'journal' => 75,
        'account' => 120,
        'party' => 105,
        'cost_center' => 75,
        'description' => 125,
        'reference' => 80,
        'debit' => 80,
        'credit' => 80,
        'balance' => 120,
    ];

    /** Column => its share of the width of a printed page. */
    private const PRINTED_SHARES = [
        'date' => 10.5,
        'entry' => 11,
        'journal' => 7,
        'account' => 13,
        'party' => 13,
        'cost_center' => 8,
        'description' => 17,
        'reference' => 9,
        'debit' => 11,
        'credit' => 11,
        'balance' => 14,
    ];

    //--------------------------------------------------
    /**
     * @return string[]
     */
    public static function all(): array
    {
        return array_keys(self::WIDTHS);
    }

    //--------------------------------------------------
    public static function width(string $column): int
    {
        return self::WIDTHS[$column];
    }

    //--------------------------------------------------
    /**
     * Width of a column on paper, in percent of the columns printed with it.
     *
     * @param  string[]  $columns
     */
    public static function printedWidth(string $column, array $columns): float
    {
        $shares = array_intersect_key(self::PRINTED_SHARES, array_flip($columns));

        return round($shares[$column] / array_sum($shares) * 100, 2);
    }

    //--------------------------------------------------
    public static function label(string $column): string
    {
        return match ($column) {
            'date' => __('Date'),
            'entry' => __('Entry #'),
            'journal' => __('Journal'),
            'account' => __('Account'),
            'party' => __('Party'),
            'cost_center' => __('Cost Center'),
            'description' => __('Description / Narration'),
            'reference' => __('Reference'),
            'debit' => __('Debit'),
            'credit' => __('Credit'),
            'balance' => __('Balance'),
        };
    }

    //--------------------------------------------------
    public static function isAmount(string $column): bool
    {
        return in_array($column, self::AMOUNTS, true);
    }

    //--------------------------------------------------
    /**
     * The cells of a total row: each amount column by its name, and the number of columns
     * the other cells stretch over.
     *
     * @param  string[]  $columns
     * @return array<int, string|int>
     */
    public static function totalCells(array $columns): array
    {
        $cells = [];

        foreach ($columns as $column) {
            if (self::isAmount($column)) {
                $cells[] = $column;
            } elseif (is_int(end($cells))) {
                $cells[array_key_last($cells)]++;
            } else {
                $cells[] = 1;
            }
        }

        return $cells;
    }

    //--------------------------------------------------
    /**
     * The side a balance is on: below zero it is on the other side of its account.
     */
    public static function side(float $balance, bool $isDebitNormal): string
    {
        return ($balance >= 0) === $isDebitNormal ? __('Dr') : __('Cr');
    }
}
