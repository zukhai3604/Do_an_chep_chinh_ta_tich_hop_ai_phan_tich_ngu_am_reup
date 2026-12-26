<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserDailyListening extends Model
{
    use HasUuids;

    protected $table = 'user_daily_listening';

    protected $fillable = [
        'user_id',
        'activity_date',
        'listened_seconds',
        'qualified_at',
    ];

    protected $casts = [
        'activity_date'    => 'date',
        'listened_seconds' => 'integer',
        'qualified_at'     => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
