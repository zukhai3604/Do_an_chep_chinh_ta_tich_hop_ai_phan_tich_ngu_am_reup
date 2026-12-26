<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class PlaylistAudio extends Pivot
{
    protected $table = 'playlist_audios';
    public $timestamps = true;

    protected $fillable = [
        'order_index',
        'added_by',
    ];

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
