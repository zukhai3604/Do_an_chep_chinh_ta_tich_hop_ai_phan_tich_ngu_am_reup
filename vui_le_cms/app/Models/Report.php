<?php

namespace App\Models;

use App\Services\Report\ReportService;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;

class Report extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'reports';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'user_id',
        'reportable_id',
        'reportable_type',
        'reason',
        'description',
        'status',
        'resolution_note',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function reportable(): MorphTo
    {
        return $this->morphTo();
    }

    public function typeKey(): string
    {
        $type = strtolower((string) $this->reportable_type);

        if (in_array($type, ReportService::ALLOWED_TYPES, true)) {
            return $type;
        }

        $map = Relation::morphMap();
        if (isset($map[$type])) {
            return $type;
        }

        foreach ($map as $key => $class) {
            if ($class === $this->reportable_type || str_ends_with(strtolower((string) $this->reportable_type), strtolower($key))) {
                return $key;
            }
        }

        return match (true) {
            str_contains($type, 'audio') => 'audio',
            str_contains($type, 'comment') => 'comment',
            str_contains($type, 'playlist') => 'playlist',
            default => 'unknown',
        };
    }

    public function typeLabel(): string
    {
        return match ($this->typeKey()) {
            'audio' => 'Bài nghe',
            'comment' => 'Bình luận',
            'playlist' => 'Playlist',
            default => 'Khác',
        };
    }

    public function reasonLabel(): string
    {
        return ReportService::reasonLabel($this->reason);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'pending' => 'Đang chờ xử lý',
            'resolved' => 'Đã xử lý vi phạm',
            'ignored' => 'Bác bỏ báo cáo',
            default => (string) $this->status,
        };
    }

    public function statusBadgeTone(): string
    {
        return match ($this->status) {
            'pending' => 'warning',
            'resolved' => 'success',
            'ignored' => 'danger',
            default => 'info',
        };
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function subjectLabel(): string
    {
        $reportable = $this->reportable;

        if ($reportable === null) {
            return 'Không xác định';
        }

        return match ($this->typeKey()) {
            'audio' => (string) ($reportable->title ?? 'Bài nghe'),
            'comment' => \Illuminate\Support\Str::limit((string) ($reportable->content ?? 'Bình luận'), 80),
            'playlist' => (string) ($reportable->name ?? 'Playlist'),
            default => 'Nội dung',
        };
    }
}
