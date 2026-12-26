<?php

namespace App\Observers;

use App\Models\AudioScript;
use App\Models\ClozeExercise;
use Illuminate\Validation\ValidationException;

class AudioScriptObserver
{
    public function updating(AudioScript $audioScript): void
    {
        if (! $audioScript->isDirty('content')) {
            return;
        }

        $hasActiveCloze = ClozeExercise::query()
            ->where('audio_id', $audioScript->audio_id)
            ->whereHas('audioSnapshot', function ($query) use ($audioScript) {
                $query->where('audio_id', $audioScript->audio_id);

                if ($audioScript->version !== null) {
                    $query->where('version', $audioScript->version);
                }
            })
            ->exists();

        if ($hasActiveCloze) {
            throw ValidationException::withMessages([
                'content' => 'Không thể sửa đổi trực tiếp kịch bản này vì nó đã được dùng để thiết kế bài tập đục lỗ đang hoạt động. Vui lòng tạo một phiên bản kịch bản mới (New Draft Version) để tránh làm lệch chỉ mục từ của học viên.',
            ]);
        }
    }
}
