<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Suggestion extends Model
{
    use HasFactory, HasUuids;

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'user_id',
        'title',
        'content',
        'status',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'open' => 'Chờ xử lý',
            'in_progress' => 'Đang xử lý',
            'closed' => 'Đã đóng',
            default => (string) $this->status,
        };
    }

    public function statusBadgeTone(): string
    {
        return match ($this->status) {
            'open' => 'warning',
            'in_progress' => 'info',
            'closed' => 'success',
            default => 'info',
        };
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    public function isInProgress(): bool
    {
        return $this->status === 'in_progress';
    }

    public function isClosed(): bool
    {
        return $this->status === 'closed';
    }
}
