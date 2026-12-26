<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AudioLine extends Model
{
    use HasUuids;

    protected $table = 'audio_lines';

    protected $fillable = [
        'audio_snapshot_id',
        'snapshot_version',
        'start_time_ms',
        'end_time_ms',
        'text',
        'order_index',
        'start_index',
        'end_index',
    ];

    protected $casts = [
        'snapshot_version' => 'integer',
        'start_time_ms' => 'integer',
        'end_time_ms' => 'integer',
        'order_index' => 'integer',
        'start_index' => 'integer',
        'end_index' => 'integer',
    ];

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(AudioSnapshot::class, 'audio_snapshot_id');
    }
}
