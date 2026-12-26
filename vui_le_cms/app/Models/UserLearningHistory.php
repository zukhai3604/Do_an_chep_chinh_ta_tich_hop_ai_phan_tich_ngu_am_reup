<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

use Illuminate\Database\Eloquent\Prunable;

class UserLearningHistory extends Model
{
    use Prunable;


    public function prunable()
    {
        return static::where('last_interacted_at', '<=', now()->subYears(2));
    }

    protected $table = 'user_learning_histories';


    public $incrementing = false;


    protected $primaryKey = null;


    protected $fillable = [
        'user_id',
        'audio_id',
        'last_listened_at',
        'last_attempted_at',
        'last_interacted_at',
    ];


    protected $casts = [
        'last_listened_at' => 'datetime',
        'last_attempted_at' => 'datetime',
        'last_interacted_at' => 'datetime',
    ];


    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }


    public function audio(): BelongsTo
    {
        return $this->belongsTo(Audio::class, 'audio_id');
    }
}
