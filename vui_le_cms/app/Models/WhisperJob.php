<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhisperJob extends Model
{
    use HasUuids;

    protected $fillable = [
        'audio_id',
        'audio_snapshot_id',
        'user_id',
        'job_id',
        'status',
        'model_used',
        'error_message',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function audio(): BelongsTo
    {
        return $this->belongsTo(Audio::class);
    }

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(AudioSnapshot::class, 'audio_snapshot_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
