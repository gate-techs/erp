<?php

namespace Modules\Accounting\Services;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Enums\FixedAssetStatus;
use Modules\Accounting\Enums\JournalEntryType;
use Modules\Accounting\Enums\JournalType;
use Modules\Accounting\Enums\RecognitionExecutionMode;
use Modules\Accounting\Models\FixedAsset;
use Modules\Accounting\Models\FixedAssetDepreciation;
use Modules\Accounting\Models\Journal;
use Modules\Accounting\Repositories\Contracts\FixedAssetRepositoryInterface;
use Throwable;

class FixedAssetService
{
    public function __construct(
        protected FixedAssetRepositoryInterface $repository,
        protected JournalEntryService $journalEntryService
    ) {}

    public function getDataTableQuery(array $filters = []): Builder
    {
        return $this->repository->getDataTableQuery($filters);
    }

    public function getSummaryStats(?int $entityId = null): array
    {
        return $this->repository->getSummaryStats($entityId);
    }

    public function findWithDetails(int $id): FixedAsset
    {
        $asset = $this->repository->findWithDetails($id);
        if (!$asset) {
            abort(404, __('Fixed asset not found.'));
        }

        return $asset;
    }

    public function generateNextCode(int $entityId): string
    {
        $count = $this->repository->countForEntityWithTrashed($entityId) + 1;
        do {
            $code = 'FA-' . str_pad((string) $count, 4, '0', STR_PAD_LEFT);
            $exists = $this->repository->codeExistsForEntity($entityId, $code);
            $count++;
        } while ($exists);

        return $code;
    }

    public function createAsset(array $data, ?int $userId = null): FixedAsset
    {
        return DB::transaction(function () use ($data, $userId) {
            $entityId = (int) $data['entity_id'];
            $userId = $userId ?? auth()->id();

            $purchaseCost = round((float) $data['purchase_cost'], 4);
            $salvageValue = round((float) ($data['salvage_value'] ?? 0), 4);
            $openingAccumulated = ($data['acquisition_type'] ?? 'purchase') === 'opening'
                ? round((float) ($data['opening_accumulated_depreciation'] ?? 0), 4)
                : 0.0;

            if ($salvageValue >= $purchaseCost) {
                throw ValidationException::withMessages([
                    'salvage_value' => [__('Salvage value must be less than purchase cost.')],
                ]);
            }

            if ($openingAccumulated > ($purchaseCost - $salvageValue)) {
                throw ValidationException::withMessages([
                    'opening_accumulated_depreciation' => [__('Opening accumulated depreciation cannot exceed depreciable cost.')],
                ]);
            }

            $depreciableAmount = round($purchaseCost - $salvageValue - $openingAccumulated, 4);
            $status = $depreciableAmount <= 0
                ? FixedAssetStatus::FULLY_DEPRECIATED->value
                : FixedAssetStatus::ACTIVE->value;

            $asset = $this->repository->create([
                'entity_id' => $entityId,
                'asset_code' => !empty($data['asset_code']) ? $data['asset_code'] : $this->generateNextCode($entityId),
                'name' => $data['name'],
                'serial_number' => $data['serial_number'] ?? null,
                'cost_center_id' => $data['cost_center_id'] ?? null,
                'asset_account_id' => (int) $data['asset_account_id'],
                'accumulated_depreciation_account_id' => (int) $data['accumulated_depreciation_account_id'],
                'depreciation_expense_account_id' => (int) $data['depreciation_expense_account_id'],
                'journal_id' => !empty($data['journal_id']) ? (int) $data['journal_id'] : null,
                'acquisition_type' => $data['acquisition_type'] ?? 'purchase',
                'payment_account_id' => !empty($data['payment_account_id']) ? (int) $data['payment_account_id'] : null,
                'purchase_date' => $data['purchase_date'],
                'depreciation_start_date' => $data['depreciation_start_date'] ?? $data['purchase_date'],
                'purchase_cost' => $purchaseCost,
                'salvage_value' => $salvageValue,
                'opening_accumulated_depreciation' => $openingAccumulated,
                'accumulated_depreciation' => $openingAccumulated,
                'useful_life_months' => max(1, (int) $data['useful_life_months']),
                'execution_mode' => $data['execution_mode'] ?? RecognitionExecutionMode::DRAFT->value,
                'status' => $status,
                'notes' => $data['notes'] ?? null,
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);

            if ($asset->acquisition_type === 'purchase' && $asset->payment_account_id) {
                $journal = $this->resolveJournal($asset);
                if (!$journal) {
                    throw ValidationException::withMessages([
                        'journal_id' => [__('No active journal found for this entity.')],
                    ]);
                }

                $narration = __('Fixed asset purchase: :code — :name', [
                    'code' => $asset->asset_code,
                    'name' => $asset->name,
                ]);
                if (!empty(trim((string) ($asset->notes ?? '')))) {
                    $narration .= ' | ' . trim((string) $asset->notes);
                }

                $entry = $this->journalEntryService->create([
                    'entity_id' => $asset->entity_id,
                    'journal_id' => $journal->id,
                    'entry_date' => $asset->purchase_date->toDateString(),
                    'accounting_date' => $asset->purchase_date->toDateString(),
                    'reference' => $asset->asset_code,
                    'entry_type' => JournalEntryType::MANUAL->value,
                    'narration' => $narration,
                    'post_immediately' => $asset->execution_mode === RecognitionExecutionMode::AUTO_POST,
                ], [
                    [
                        'account_id' => $asset->asset_account_id,
                        'cost_center_id' => $asset->cost_center_id,
                        'description' => $narration,
                        'debit' => $purchaseCost,
                        'credit' => 0,
                        'line_order' => 1,
                    ],
                    [
                        'account_id' => $asset->payment_account_id,
                        'cost_center_id' => $asset->cost_center_id,
                        'description' => $narration,
                        'debit' => 0,
                        'credit' => $purchaseCost,
                        'line_order' => 2,
                    ],
                ], $userId);

                $asset = $this->repository->update($asset, ['acquisition_journal_entry_id' => $entry->id]);
            }

            if ($depreciableAmount > 0) {
                $this->buildSchedule($asset);
            }

            return $asset->fresh(['depreciations']);
        });
    }

    /**
     * Assets of one purchase invoice line. The entry of the invoice already recorded their cost, so they
     * get no entry of their own, and they stay drafts without depreciation until activateAsset().
     *
     * @param array $data the fields the assets share, with the total cost in purchase_cost
     */
    public function createPurchasedDrafts(array $data, int $count): void
    {
        $total = round((float) $data['purchase_cost'], 4);
        $unitCost = round($total / $count, 3);

        for ($i = 1; $i <= $count; $i++) {
            $this->repository->create([
                ...$data,
                'asset_code' => $this->generateNextCode((int) $data['entity_id']),
                'acquisition_type' => 'purchase',
                // The last asset takes the rounding difference, so together they equal the invoice line
                'purchase_cost' => $i === $count ? round($total - $unitCost * ($count - 1), 4) : $unitCost,
                'execution_mode' => RecognitionExecutionMode::DRAFT->value,
                'status' => FixedAssetStatus::DRAFT->value,
            ]);
        }
    }

    /** The accountant reviewed the draft: from now on it depreciates. */
    public function activateAsset(FixedAsset $asset, ?int $userId = null): FixedAsset
    {
        return DB::transaction(function () use ($asset, $userId) {
            $asset = $this->repository->lock($asset->id);

            if (!$asset->isDraft()) {
                throw ValidationException::withMessages([
                    'status' => [__('Only a draft asset can be activated.')],
                ]);
            }

            if ((float) $asset->salvage_value > 0 && (float) $asset->salvage_value >= (float) $asset->purchase_cost) {
                throw ValidationException::withMessages([
                    'salvage_value' => [__('Salvage value must be less than purchase cost.')],
                ]);
            }

            $asset = $this->repository->update($asset, [
                'status' => $asset->depreciable_amount > 0 ? FixedAssetStatus::ACTIVE->value : FixedAssetStatus::FULLY_DEPRECIATED->value,
                'updated_by' => $userId ?? auth()->id(),
            ]);
            $this->buildSchedule($asset);

            return $asset;
        });
    }

    public function buildSchedule(FixedAsset $asset): void
    {
        $months = max(1, (int) $asset->useful_life_months);
        $depreciable = round((float) $asset->purchase_cost - (float) $asset->salvage_value - (float) $asset->opening_accumulated_depreciation, 4);

        if ($depreciable <= 0) {
            return;
        }

        $monthlyBase = round($depreciable / $months, 4);
        $runningAccum = (float) $asset->opening_accumulated_depreciation;
        $remaining = $depreciable;
        $startDate = $asset->depreciation_start_date->copy()->startOfDay();
        $rows = [];
        $now = now();

        for ($i = 1; $i <= $months; $i++) {
            $depDate = $startDate->copy()->addMonthsNoOverflow($i - 1)->endOfMonth();
            $amount = ($i === $months) ? round($remaining, 4) : min($monthlyBase, round($remaining, 4));
            $remaining = round($remaining - $amount, 4);
            $runningAccum = round($runningAccum + $amount, 4);
            $nbv = round(max(0, (float) $asset->purchase_cost - $runningAccum), 4);

            $rows[] = [
                'fixed_asset_id' => $asset->id,
                'entity_id' => $asset->entity_id,
                'period_number' => $i,
                'depreciation_date' => $depDate->toDateString(),
                'period_key' => $depDate->format('Y-m'),
                'amount' => $amount,
                'accumulated_after' => $runningAccum,
                'net_book_value_after' => $nbv,
                'status' => 'pending',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $this->repository->insertDepreciationSchedule($rows);
    }

    public function updateAsset(FixedAsset $asset, array $data, ?int $userId = null): FixedAsset
    {
        return DB::transaction(function () use ($asset, $data, $userId) {
            $userId = $userId ?? auth()->id();
            $hasPostedDep = $asset->depreciations()
                ->whereIn('status', ['posted', 'draft'])
                ->exists();

            $payload = [
                'asset_code' => $data['asset_code'] ?? $asset->asset_code,
                'name' => $data['name'] ?? $asset->name,
                'serial_number' => $data['serial_number'] ?? null,
                'cost_center_id' => !empty($data['cost_center_id']) ? (int) $data['cost_center_id'] : null,
                'journal_id' => !empty($data['journal_id']) ? (int) $data['journal_id'] : $asset->journal_id,
                'execution_mode' => $data['execution_mode'] ?? $asset->execution_mode,
                'notes' => $data['notes'] ?? null,
                'updated_by' => $userId,
            ];

            $rebuildSchedule = false;
            if (!$hasPostedDep && $asset->status->value !== 'disposed') {
                // The cost of an asset from a purchase invoice is the one its entry recorded
                $newCost = isset($data['purchase_cost']) && !$asset->purchase_invoice_item_id ? round((float) $data['purchase_cost'], 4) : (float) $asset->purchase_cost;
                $newSalvage = isset($data['salvage_value']) ? round((float) $data['salvage_value'], 4) : (float) $asset->salvage_value;
                $newOpening = isset($data['opening_accumulated_depreciation']) ? round((float) $data['opening_accumulated_depreciation'], 4) : (float) $asset->opening_accumulated_depreciation;
                $newLife = isset($data['useful_life_months']) ? (int) $data['useful_life_months'] : (int) $asset->useful_life_months;
                $newStart = $data['depreciation_start_date'] ?? $asset->depreciation_start_date?->toDateString();

                $financialChanged =
                    $newCost !== (float) $asset->purchase_cost ||
                    $newSalvage !== (float) $asset->salvage_value ||
                    $newOpening !== (float) $asset->opening_accumulated_depreciation ||
                    $newLife !== (int) $asset->useful_life_months ||
                    $newStart !== $asset->depreciation_start_date?->toDateString();

                $payload = array_merge($payload, [
                    'asset_account_id' => !empty($data['asset_account_id']) ? (int) $data['asset_account_id'] : $asset->asset_account_id,
                    'accumulated_depreciation_account_id' => !empty($data['accumulated_depreciation_account_id']) ? (int) $data['accumulated_depreciation_account_id'] : $asset->accumulated_depreciation_account_id,
                    'depreciation_expense_account_id' => !empty($data['depreciation_expense_account_id']) ? (int) $data['depreciation_expense_account_id'] : $asset->depreciation_expense_account_id,
                    'purchase_date' => $data['purchase_date'] ?? $asset->purchase_date?->toDateString(),
                    'depreciation_start_date' => $newStart,
                    'purchase_cost' => $newCost,
                    'salvage_value' => $newSalvage,
                    'opening_accumulated_depreciation' => $newOpening,
                    'accumulated_depreciation' => $newOpening,
                    'useful_life_months' => $newLife,
                ]);

                // A draft gets its schedule when it is activated
                $rebuildSchedule = $financialChanged && !$asset->isDraft();
            }

            $asset->update($payload);
            $asset->refresh();

            if ($rebuildSchedule) {
                $asset->depreciations()->where('status', 'pending')->delete();
                $this->buildSchedule($asset);
            }

            return $asset->fresh();
        });
    }

    public function togglePause(FixedAsset $asset, ?int $userId = null): FixedAsset
    {
        if (!in_array($asset->status, [FixedAssetStatus::ACTIVE, FixedAssetStatus::PAUSED], true)) {
            throw ValidationException::withMessages([
                'status' => [__('Only active or paused assets can change pause status.')],
            ]);
        }

        $newStatus = $asset->status === FixedAssetStatus::ACTIVE
            ? FixedAssetStatus::PAUSED->value
            : FixedAssetStatus::ACTIVE->value;

        return $this->repository->update($asset, [
            'status' => $newStatus,
            'updated_by' => $userId ?? auth()->id(),
        ]);
    }

    public function deleteAsset(FixedAsset $asset): bool
    {
        // The entry of a draft belongs to its purchase invoice
        if (!$asset->isDraft() && $this->repository->hasLinkedJournalEntries($asset)) {
            throw ValidationException::withMessages([
                'delete' => [__('Cannot delete an asset that already has linked journal entries. Dispose it instead.')],
            ]);
        }

        return $this->repository->delete($asset);
    }

    public function runDueDepreciations(?Carbon $asOfDate = null, ?int $entityId = null, ?int $userId = null): array
    {
        $date = ($asOfDate ?? now())->copy()->startOfDay();
        $dueItems = $this->repository->getDueDepreciations($date, $entityId);

        $summary = [
            'date' => $date->toDateString(),
            'processed' => 0,
            'failed' => 0,
        ];

        foreach ($dueItems as $item) {
            try {
                $this->processDepreciationLine($item, $userId);
                $summary['processed']++;
            } catch (Throwable $e) {
                $summary['failed']++;
                Log::error('Fixed asset depreciation failed', [
                    'depreciation_id' => $item->id,
                    'asset_id' => $item->fixed_asset_id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $summary;
    }

    public function processDepreciationLine(FixedAssetDepreciation $line, ?int $userId = null): FixedAssetDepreciation
    {
        return DB::transaction(function () use ($line, $userId) {
            $asset = $line->asset;
            $journal = $this->resolveJournal($asset);

            if (!$journal) {
                throw ValidationException::withMessages([
                    'journal_id' => [__('No active journal found for this entity.')],
                ]);
            }

            $amount = round((float) $line->amount, 4);
            $narration = __('Monthly depreciation (:code — :name) — :period (:num/:total)', [
                'code' => $asset->asset_code,
                'name' => $asset->name,
                'period' => $line->period_key,
                'num' => $line->period_number,
                'total' => $asset->useful_life_months,
            ]);
            if (!empty(trim((string) ($asset->notes ?? '')))) {
                $narration .= ' | ' . trim((string) $asset->notes);
            }

            $entry = $this->journalEntryService->create([
                'entity_id' => $asset->entity_id,
                'journal_id' => $journal->id,
                'entry_date' => $line->depreciation_date->toDateString(),
                'accounting_date' => $line->depreciation_date->toDateString(),
                'reference' => 'DEP-' . $asset->asset_code . '-' . $line->period_key,
                'entry_type' => JournalEntryType::MANUAL->value,
                'narration' => $narration,
                'post_immediately' => $asset->execution_mode === RecognitionExecutionMode::AUTO_POST,
            ], [
                [
                    'account_id' => $asset->depreciation_expense_account_id,
                    'cost_center_id' => $asset->cost_center_id,
                    'description' => $narration,
                    'debit' => $amount,
                    'credit' => 0,
                    'line_order' => 1,
                ],
                [
                    'account_id' => $asset->accumulated_depreciation_account_id,
                    'cost_center_id' => $asset->cost_center_id,
                    'description' => $narration,
                    'debit' => 0,
                    'credit' => $amount,
                    'line_order' => 2,
                ],
            ], $userId);

            $line->update([
                'status' => $entry->isPosted() ? 'posted' : 'draft',
                'journal_entry_id' => $entry->id,
                'processed_at' => now(),
            ]);

            $newAccumulated = round((float) $asset->accumulated_depreciation + $amount, 4);
            $hasPending = $this->repository->hasPendingDepreciations($asset);

            $this->repository->update($asset, [
                'accumulated_depreciation' => $newAccumulated,
                'status' => $hasPending ? FixedAssetStatus::ACTIVE->value : FixedAssetStatus::FULLY_DEPRECIATED->value,
            ]);

            return $line->fresh();
        });
    }

    public function disposeAsset(FixedAsset $asset, array $data, ?int $userId = null): FixedAsset
    {
        if ($asset->status === FixedAssetStatus::DISPOSED) {
            throw ValidationException::withMessages([
                'status' => [__('This asset has already been disposed.')],
            ]);
        }

        if ($asset->isDraft()) {
            throw ValidationException::withMessages([
                'status' => [__('Activate the asset before disposing of it.')],
            ]);
        }

        return DB::transaction(function () use ($asset, $data, $userId) {
            $userId = $userId ?? auth()->id();
            $disposalDate = Carbon::parse($data['disposal_date'])->toDateString();
            $disposalAmount = round((float) ($data['disposal_amount'] ?? 0), 4);
            $proceedsAccountId = !empty($data['proceeds_account_id']) ? (int) $data['proceeds_account_id'] : null;
            $gainLossAccountId = !empty($data['gain_loss_account_id']) ? (int) $data['gain_loss_account_id'] : null;

            $cost = round((float) $asset->purchase_cost, 4);
            $accumulated = round((float) $asset->accumulated_depreciation, 4);
            $nbv = round(max(0, $cost - $accumulated), 4);
            $gainOrLoss = round($disposalAmount - $nbv, 4);

            if ($disposalAmount > 0 && !$proceedsAccountId) {
                throw ValidationException::withMessages([
                    'proceeds_account_id' => [__('Please select a bank/cash account for the sale proceeds.')],
                ]);
            }

            if (abs($gainOrLoss) > 0.0001 && !$gainLossAccountId) {
                throw ValidationException::withMessages([
                    'gain_loss_account_id' => [__('Please select a gain/loss account for the disposal difference.')],
                ]);
            }

            $journal = $this->resolveJournal($asset);
            if (!$journal) {
                throw ValidationException::withMessages([
                    'journal_id' => [__('No active journal found for this entity.')],
                ]);
            }

            $narration = __('Fixed asset disposal: :code — :name', [
                'code' => $asset->asset_code,
                'name' => $asset->name,
            ]);
            $disposalNoteText = trim((string) ($data['disposal_notes'] ?? $asset->notes ?? ''));
            if ($disposalNoteText !== '') {
                $narration .= ' | ' . $disposalNoteText;
            }

            $lines = [];
            $order = 1;

            if ($disposalAmount > 0 && $proceedsAccountId) {
                $lines[] = [
                    'account_id' => $proceedsAccountId,
                    'cost_center_id' => $asset->cost_center_id,
                    'description' => $narration,
                    'debit' => $disposalAmount,
                    'credit' => 0,
                    'line_order' => $order++,
                ];
            }

            if ($accumulated > 0) {
                $lines[] = [
                    'account_id' => $asset->accumulated_depreciation_account_id,
                    'cost_center_id' => $asset->cost_center_id,
                    'description' => $narration,
                    'debit' => $accumulated,
                    'credit' => 0,
                    'line_order' => $order++,
                ];
            }

            if ($gainOrLoss < -0.0001 && $gainLossAccountId) {
                $lines[] = [
                    'account_id' => $gainLossAccountId,
                    'cost_center_id' => $asset->cost_center_id,
                    'description' => $narration,
                    'debit' => abs($gainOrLoss),
                    'credit' => 0,
                    'line_order' => $order++,
                ];
            }

            $lines[] = [
                'account_id' => $asset->asset_account_id,
                'cost_center_id' => $asset->cost_center_id,
                'description' => $narration,
                'debit' => 0,
                'credit' => $cost,
                'line_order' => $order++,
            ];

            if ($gainOrLoss > 0.0001 && $gainLossAccountId) {
                $lines[] = [
                    'account_id' => $gainLossAccountId,
                    'cost_center_id' => $asset->cost_center_id,
                    'description' => $narration,
                    'debit' => 0,
                    'credit' => $gainOrLoss,
                    'line_order' => $order++,
                ];
            }

            $entry = $this->journalEntryService->create([
                'entity_id' => $asset->entity_id,
                'journal_id' => $journal->id,
                'entry_date' => $disposalDate,
                'accounting_date' => $disposalDate,
                'reference' => 'DISP-' . $asset->asset_code,
                'entry_type' => JournalEntryType::MANUAL->value,
                'narration' => $narration,
                'post_immediately' => $asset->execution_mode === RecognitionExecutionMode::AUTO_POST,
            ], $lines, $userId);

            $this->repository->cancelPendingDepreciations($asset);

            return $this->repository->update($asset, [
                'status' => FixedAssetStatus::DISPOSED->value,
                'disposal_date' => $disposalDate,
                'disposal_amount' => $disposalAmount,
                'disposal_journal_entry_id' => $entry->id,
                'disposal_notes' => $data['disposal_notes'] ?? null,
                'updated_by' => $userId,
            ]);
        });
    }

    protected function resolveJournal(FixedAsset $asset): ?Journal
    {
        if ($asset->journal && $asset->journal->is_active) {
            return $asset->journal;
        }

        return Journal::where('entity_id', $asset->entity_id)
            ->where('is_active', true)
            ->orderByRaw("CASE WHEN type = ? THEN 0 ELSE 1 END", [JournalType::GENERAL->value])
            ->first();
    }
}
