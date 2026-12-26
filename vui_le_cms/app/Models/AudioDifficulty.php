<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AudioDifficulty extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = ['name', 'level'];

    public function audios()
    {
        return $this->hasMany(Audio::class, 'difficulty_id');
    }
}
