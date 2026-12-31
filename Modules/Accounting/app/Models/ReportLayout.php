<?php

namespace Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Model;

class ReportLayout extends Model
{
    protected $table = 'accounting_report_layouts';

    protected $fillable = ['user_id', 'report', 'settings'];

    protected $casts = ['settings' => 'array'];
}
