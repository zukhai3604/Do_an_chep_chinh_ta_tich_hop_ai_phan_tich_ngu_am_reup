<?php

namespace App\Models\Concerns;

use App\Models\Report;

trait HasReports
{
    public function reports()
    {
        return $this->morphMany(Report::class, 'reportable');
    }
}
