<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttemptAiFeedback extends Model
{
    use HasUuids;

    protected $table = 'attempt_ai_feedbacks';

    protected $fillable = [
        'attempt_id',
        'analysis_json',
        'model',
    ];

    protected $casts = [
        'analysis_json' => 'array',
    ];

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(ClozeAttempt::class, 'attempt_id');
    }
}
