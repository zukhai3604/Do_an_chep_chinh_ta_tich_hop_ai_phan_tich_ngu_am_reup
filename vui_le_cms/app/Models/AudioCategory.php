<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AudioCategory extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = ['name', 'slug'];

    protected static function booted()
    {
        static::saving(function ($category) {
            if ($category->isDirty('name')) {
                $category->slug = \Illuminate\Support\Str::slug($category->name);
            }
        });
    }

    public function audios()
    {
        return $this->hasMany(Audio::class, 'category_id');
    }
}
