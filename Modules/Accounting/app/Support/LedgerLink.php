<?php

namespace Modules\Accounting\Support;

/**
 * Address of what is behind a figure of a report, with the entity, cost center and period of that
 * report. Without the permission to open it there is no address.
 */
class LedgerLink
{
    private const SHARED_FILTERS = ['entity_id', 'fiscal_year_id', 'cost_center_id', 'from_date', 'to_date', 'status'];

    private static array $allowed = [];

    //--------------------------------------------------
    /** Statement of an account (account_id) or a party (party). */
    public static function statement(array $filters): ?string
    {
        return self::to('accounting.reports.account-statement', 'accounting.reports.account-statement', $filters);
    }

    //--------------------------------------------------
    /** The general ledger, for example of a set of accounts (account_set). */
    public static function ledger(array $filters): ?string
    {
        return self::to('accounting.reports.general-ledger', 'accounting.reports.general-ledger', ['group_by' => 'account', ...$filters]);
    }

    //--------------------------------------------------
    public static function purchaseInvoice(?int $id): ?string
    {
        return $id && self::can('inventory.purchases.view') ? route('inventory.purchases.show', $id) : null;
    }

    //--------------------------------------------------
    public static function salesInvoice(?int $id): ?string
    {
        return $id && self::can('inventory.sales.view') ? route('inventory.sales.show', $id) : null;
    }

    //--------------------------------------------------
    /** Issue, transfer or count of stock. */
    public static function stockDocument(?int $id, bool $isCount): ?string
    {
        $screen = $isCount ? 'inventory.counts' : 'inventory.movements';

        return $id && self::can("$screen.view") ? route("$screen.show", $id) : null;
    }

    //--------------------------------------------------
    public static function fixedAsset(int $id): ?string
    {
        return self::can('accounting.fixed-assets.view') ? route('accounting.fixed-assets.show', $id) : null;
    }

    //--------------------------------------------------
    /** Asked once: a report has thousands of rows, and each question takes milliseconds. */
    private static function can(string $permission): bool
    {
        $user = auth()->user();

        return self::$allowed[$user?->id][$permission] ??= (bool) $user?->can($permission);
    }

    //--------------------------------------------------
    private static function to(string $route, string $permission, array $filters): ?string
    {
        if (! self::can($permission)) {
            return null;
        }

        $shared = request()->only(self::SHARED_FILTERS);

        if (request()->filled('as_of')) {
            $shared['to_date'] = request('as_of');
        }

        return route($route, array_filter([...$shared, ...$filters], fn ($value) => $value !== null && $value !== ''));
    }
}
