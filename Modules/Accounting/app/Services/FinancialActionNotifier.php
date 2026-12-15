<?php

namespace Modules\Accounting\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Modules\Accounting\Mail\FinancialActionMail;
use Modules\Accounting\Models\JournalEntry;
use Modules\Settings\Models\EmailTemplate;

/**
 * Sends the accountant (role: محاسب) an email for every financial action.
 *
 * Recipients are resolved from the roles configured in
 * config('accounting.financial_notifications.roles'); the message body can be
 * edited from Settings → Email Templates (code: acc_financial_action), otherwise a
 * built-in Arabic template is used. Delivery always uses the project mail settings.
 */
class FinancialActionNotifier
{
    public const TEMPLATE_CODE = 'acc_financial_action';

    //--------------------------------------------------
    public function isEnabled(): bool
    {
        return (bool) config('accounting.financial_notifications.enabled', true);
    }

    //--------------------------------------------------
    /**
     * Users whose role is the accountant role (plus any extra addresses in config).
     *
     * @return Collection<int, User>
     */
    public function recipients(): Collection
    {
        $roleNames = array_filter((array) config('accounting.financial_notifications.roles', []));
        $roleNames = $roleNames ?: ['محاسب', 'accountant', 'accountant_manager', 'مدير الحسابات', 'Accountant'];

        $users = User::query()
            ->where('is_active', true)
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->whereHas('roles', function ($query) use ($roleNames) {
                $query->whereIn('name', $roleNames)
                    ->orWhereIn('name_ar', $roleNames)
                    ->orWhereIn('name_en', $roleNames);
            })
            ->get();

        return $users->unique('email')->values();
    }

    //--------------------------------------------------
    /**
     * Notify the accountant about a financial action.
     *
     * @param string $actionTitle Human readable action, e.g. "ترحيل قيد يومية".
     * @param array{
     *     entry_number?: string|null,
     *     amount?: float|string|null,
     *     entity_name?: string|null,
     *     action_date?: string|null,
     *     performed_by?: string|null,
     *     url?: string|null,
     *     details?: array<string, string|float|null>,
     *     module?: string|null
     * } $context
     */
    public function notify(string $actionTitle, array $context = []): void
    {
        if (!$this->isEnabled()) {
            return;
        }

        $send = function () use ($actionTitle, $context) {
            $this->dispatch($actionTitle, $context);
        };

        // Never send for a transaction that may still roll back. In tests the
        // database is wrapped in a transaction that never commits, so send at once.
        if (DB::transactionLevel() > 0 && !app()->runningUnitTests()) {
            DB::afterCommit($send);
            return;
        }

        $send();
    }

    //--------------------------------------------------
    /**
     * Convenience wrapper for journal entry actions.
     */
    public function journalEntryAction(string $actionTitle, JournalEntry $entry, array $details = []): void
    {
        $entry->loadMissing(['entity.translations', 'journal.translations', 'lines']);

        $this->notify($actionTitle, [
            'module' => 'accounting',
            'entry_number' => $entry->entry_number,
            'amount' => number_format((float) $entry->total_debit, 3),
            'entity_name' => $entry->entity?->translate(app()->getLocale())?->name ?? $entry->entity?->code,
            'action_date' => $entry->entry_date?->format('Y-m-d'),
            'performed_by' => auth()->user()?->name ?? __('System'),
            'url' => route('accounting.journal-entries.show', $entry->id),
            'details' => array_merge([
                'البيان' => $entry->narration,
                'دفتر اليومية' => $entry->journal?->translate(app()->getLocale())?->name ?? $entry->journal?->code,
                'عدد الأسطر' => (string) $entry->lines->count(),
            ], $details),
        ]);
    }

    //--------------------------------------------------
    protected function dispatch(string $actionTitle, array $context): void
    {
        $recipients = $this->recipients();
        $extraEmails = array_filter((array) config('accounting.financial_notifications.extra_emails', []));

        if ($recipients->isEmpty() && empty($extraEmails)) {
            Log::warning('FinancialActionNotifier: no active user with the accountant role — email skipped.', [
                'action' => $actionTitle,
            ]);
            return;
        }

        [$subject, $bodyHtml] = $this->renderContent($actionTitle, $context);
        $rows = $this->buildRows($actionTitle, $context);

        foreach ($recipients as $recipient) {
            $this->sendTo($recipient->email, $recipient->name, $subject, $bodyHtml, $rows, $context, $actionTitle);
        }

        // Fixed addresses configured on top of the accountant role.
        $known = $recipients->pluck('email')->map(fn ($email) => strtolower((string) $email))->all();

        foreach ((array) config('accounting.financial_notifications.extra_emails', []) as $extraEmail) {
            $extraEmail = trim((string) $extraEmail);

            if ($extraEmail === '' || !filter_var($extraEmail, FILTER_VALIDATE_EMAIL) || in_array(strtolower($extraEmail), $known, true)) {
                continue;
            }

            $this->sendTo($extraEmail, '', $subject, $bodyHtml, $rows, $context, $actionTitle);
        }
    }

    //--------------------------------------------------
    protected function sendTo(string $email, string $name, string $subject, string $bodyHtml, array $rows, array $context, string $actionTitle): void
    {
        try {
            Mail::to($email)->send(new FinancialActionMail(
                subjectLine: $subject,
                bodyHtml: $bodyHtml,
                rows: $rows,
                actionUrl: $context['url'] ?? null,
                actionText: __('عرض الحركة في النظام'),
                recipientName: $name,
            ));
        } catch (\Throwable $e) {
            Log::error('FinancialActionNotifier: failed to email the accountant.', [
                'action' => $actionTitle,
                'recipient' => $email,
                'error' => $e->getMessage(),
            ]);
        }
    }

    //--------------------------------------------------
    /**
     * @return array{0: string, 1: string} [subject, body html]
     */
    protected function renderContent(string $actionTitle, array $context): array
    {
        $data = $this->placeholders($actionTitle, $context);

        $template = EmailTemplate::query()->where('code', self::TEMPLATE_CODE)->where('is_active', true)->first();

        if ($template) {
            $locale = app()->getLocale();

            return [
                $template->renderSubject($data, $locale) ?: $actionTitle,
                $template->renderBody($data, $locale),
            ];
        }

        $body = '<p style="margin:0 0 10px;">تم تنفيذ حركة مالية جديدة في النظام تحتاج إلى علمكم:</p>'
            . '<p style="margin:0 0 6px;font-size:16px;font-weight:700;color:#0f2d59;">' . e($actionTitle) . '</p>'
            . '<p style="margin:0;">' . e($data['{performed_by}']) . ' — ' . e($data['{action_date}']) . '</p>';

        return [$actionTitle . ($data['{entry_number}'] ? ' — ' . $data['{entry_number}'] : ''), $body];
    }

    //--------------------------------------------------
    protected function buildRows(string $actionTitle, array $context): array
    {
        $rows = [['label' => __('الإجراء'), 'value' => $actionTitle]];

        if (!empty($context['entry_number'])) {
            $rows[] = ['label' => __('رقم المستند'), 'value' => (string) $context['entry_number']];
        }
        if (isset($context['amount']) && $context['amount'] !== null && $context['amount'] !== '') {
            $rows[] = ['label' => __('المبلغ'), 'value' => (string) $context['amount']];
        }
        if (!empty($context['entity_name'])) {
            $rows[] = ['label' => __('الكيان المحاسبي'), 'value' => (string) $context['entity_name']];
        }
        if (!empty($context['action_date'])) {
            $rows[] = ['label' => __('التاريخ'), 'value' => (string) $context['action_date']];
        }
        if (!empty($context['performed_by'])) {
            $rows[] = ['label' => __('بواسطة'), 'value' => (string) $context['performed_by']];
        }

        foreach ((array) ($context['details'] ?? []) as $label => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $rows[] = ['label' => (string) $label, 'value' => (string) $value];
        }

        return $rows;
    }

    //--------------------------------------------------
    protected function placeholders(string $actionTitle, array $context): array
    {
        return [
            '{app_name}' => config('app.name', 'ALA ORBIT'),
            '{company_name}' => config('app.name', 'ALA ORBIT'),
            '{action_title}' => $actionTitle,
            '{entry_number}' => (string) ($context['entry_number'] ?? ''),
            '{amount}' => (string) ($context['amount'] ?? ''),
            '{entity_name}' => (string) ($context['entity_name'] ?? ''),
            '{action_date}' => (string) ($context['action_date'] ?? now()->format('Y-m-d H:i')),
            '{performed_by}' => (string) ($context['performed_by'] ?? (auth()->user()?->name ?? __('System'))),
            '{entry_url}' => (string) ($context['url'] ?? url('/accounting')),
            '{action_url}' => (string) ($context['url'] ?? url('/accounting')),
            '{system_url}' => url('/'),
            '{current_year}' => date('Y'),
        ];
    }
}
