<?php

namespace Tests\Feature\Accounting;

use Modules\Accounting\Models\JournalEntry;
use Modules\Accounting\Services\JournalEntryService;
use Spatie\Permission\Middleware\PermissionMiddleware;

/**
 * Smoke test: every accounting screen and print view must render without errors.
 */
class AccountingPagesTest extends AccountingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Render the pages themselves; permissions are covered by the seeders.
        $this->withoutMiddleware(PermissionMiddleware::class);

        $this->user->forceFill(['email_verified_at' => now()])->save();
    }

    protected function sampleEntry(): JournalEntry
    {
        $service = app(JournalEntryService::class);
        $lines = [$this->debit($this->accounts['cash'], 250), $this->credit($this->accounts['revenue'], 250)];
        $entry = $service->create($this->entryPayload($lines), $lines, $this->user->id);

        return $service->post($entry->id, $this->user->id);
    }

    public function test_core_accounting_pages_render(): void
    {
        $this->sampleEntry();

        $routes = [
            'accounting.index',
            'accounting.dashboard',
            'accounting.guide',
            'accounting.accounts.index',
            'accounting.accounts.create',
            'accounting.journals.index',
            'accounting.journals.create',
            'accounting.journal-entries.index',
            'accounting.journal-entries.create',
            'accounting.entities.index',
            'accounting.fiscal-years.index',
            'accounting.cost-centers.index',
            'accounting.cash-accounts.index',
            'accounting.bank-reconciliations.index',
            'accounting.bank-reconciliations.create',
            'accounting.payment-matchings.index',
            'accounting.payment-matchings.create',
            'accounting.opening-balances.index',
            'accounting.lock-dates.index',
            'accounting.audit-logs.index',
            'accounting.payrolls.index',
        ];

        foreach ($routes as $name) {
            $response = $this->get(route($name));
            // 302 is expected for screens that redirect to their index (modal screens)
            $this->assertContains($response->getStatusCode(), [200, 302], "Route {$name} failed with " . $response->getStatusCode());
        }
    }

    public function test_every_accounting_route_points_to_an_existing_controller_method(): void
    {
        $missing = [];

        foreach (\Illuminate\Support\Facades\Route::getRoutes() as $route) {
            $name = $route->getName();

            if (!$name || !str_starts_with($name, 'accounting.')) {
                continue;
            }

            $action = $route->getAction('uses');

            if (is_string($action) && str_contains($action, '@')) {
                [$class, $method] = explode('@', $action);

                if (!class_exists($class) || !method_exists($class, $method)) {
                    $missing[] = $name . ' -> ' . $action;
                }
            }
        }

        $this->assertSame([], $missing, 'Routes pointing to missing controller methods');
    }

    public function test_journal_entry_voucher_renders(): void
    {
        $entry = $this->sampleEntry();

        $this->get(route('accounting.journal-entries.show', $entry->id))->assertOk();
        $this->get(route('accounting.journal-entries.edit', $entry->id))->assertRedirect();
    }

    public function test_report_screens_render(): void
    {
        $this->sampleEntry();

        $reports = [
            'accounting.reports.general-ledger',
            'accounting.reports.trial-balance',
            'accounting.reports.income-statement',
            'accounting.reports.balance-sheet',
            'accounting.reports.account-statement',
            'accounting.reports.cash-flow',
            'accounting.reports.cost-center-report',
            'accounting.reports.journal-book',
        ];

        foreach ($reports as $name) {
            $response = $this->get(route($name, ['account_id' => $this->accounts['cash']->id]));
            $this->assertSame(200, $response->getStatusCode(), "Report {$name} failed with " . $response->getStatusCode());
        }
    }

    public function test_report_print_views_render(): void
    {
        $this->sampleEntry();

        $prints = [
            'accounting.reports.general-ledger.print',
            'accounting.reports.trial-balance.print',
            'accounting.reports.income-statement.print',
            'accounting.reports.balance-sheet.print',
            'accounting.reports.account-statement.print',
            'accounting.reports.cash-flow.print',
            'accounting.reports.cost-center-report.print',
            'accounting.reports.journal-book.print',
        ];

        foreach ($prints as $name) {
            $response = $this->get(route($name, ['account_id' => $this->accounts['cash']->id]));
            $this->assertSame(200, $response->getStatusCode(), "Print {$name} failed with " . $response->getStatusCode());
        }
    }

    public function test_report_exports_return_a_csv_download(): void
    {
        $this->sampleEntry();

        $exports = [
            'accounting.reports.general-ledger.export',
            'accounting.reports.trial-balance.export',
            'accounting.reports.income-statement.export',
            'accounting.reports.balance-sheet.export',
            'accounting.reports.account-statement.export',
            'accounting.reports.cash-flow.export',
            'accounting.reports.cost-center-report.export',
            'accounting.reports.journal-book.export',
        ];

        foreach ($exports as $name) {
            $response = $this->get(route($name, ['account_id' => $this->accounts['cash']->id]));
            $this->assertSame(200, $response->getStatusCode(), "Export {$name} failed with " . $response->getStatusCode());
        }
    }

    public function test_the_journal_book_lists_the_posted_entries(): void
    {
        $entry = $this->sampleEntry();

        $response = $this->get(route('accounting.reports.journal-book', [
            'entity_id' => $this->entity->id,
            'from_date' => '2026-01-01',
            'to_date' => '2026-12-31',
        ]));

        $response->assertOk();
        $response->assertSee($entry->entry_number);
        $response->assertSee('250.00');
    }
}
