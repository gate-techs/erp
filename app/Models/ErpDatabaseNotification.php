<?php

namespace App\Models;

use Illuminate\Notifications\DatabaseNotification;

class ErpDatabaseNotification extends DatabaseNotification
{
    /**
     * Dedicated notifications table so ERP Laravel UUID notifications
     * never collide with the legacy `api_astro.notifications` table.
     *
     * @var string
     */
    protected $table = 'erp_notifications';
}
