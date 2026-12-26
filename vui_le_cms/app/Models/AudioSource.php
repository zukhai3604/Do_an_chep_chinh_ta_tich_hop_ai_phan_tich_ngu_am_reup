<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AudioSource extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'audio_sources';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'name',
        'slug',
    ];


    public function audios()
    {
        return $this->hasMany(Audio::class, 'audio_source_id');
    }
}
