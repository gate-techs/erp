<?php

namespace Modules\Accounting\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Accounting\Events\JournalEntryPosted;
use Modules\Accounting\Events\JournalEntryReversed;
use Modules\Accounting\Listeners\SettleVoucherDocuments;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event handler mappings for the application.
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        JournalEntryPosted::class => [SettleVoucherDocuments::class . '@posted'],
        JournalEntryReversed::class => [SettleVoucherDocuments::class . '@reversed'],
    ];

    /**
     * Indicates if events should be discovered.
     *
     * @var bool
     */
    protected static $shouldDiscoverEvents = true;

    /**
     * Configure the proper event listeners for email verification.
     */
    protected function configureEmailVerification(): void {}
}
