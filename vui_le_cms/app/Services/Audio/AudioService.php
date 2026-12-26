<?php

namespace App\Services\Audio;

use App\Models\Audio;
use App\Models\AudioScript;
use App\Models\AudioSnapshot;
use App\Models\User;
use App\Services\Auth\CmsPermissionService;
use App\Services\Cloze\ClozeExerciseResolver;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;


class AudioService
{

    public function getList(array $filters): LengthAwarePaginator
    {
        $query = Audio::where('status', 'approved')
            ->where('is_enabled', true)
            ->whereNotNull('current_snapshot_id')
            ->with([
                'user:id,name,avatar_public_id',
                'user.roles',
                'currentSnapshot.createdByUser',
                'currentSnapshot.publishedByUser',
                'currentSnapshot.clozeExercises',
                'audioSource',
                'audioCategory',
                'audioTags',
                'audioTopics'
            ]);

        $diffId = $filters['difficulty_id'] ?? $filters['difficulty'] ?? null;
        if (!empty($diffId)) {
            $query->where('difficulty_id', $diffId);
        }

        $catId = $filters['category_id'] ?? $filters['category'] ?? null;
        if (!empty($catId)) {
            $query->where('category_id', $catId);
        }

        $tagIds = [];
        if (!empty($filters['tag_id'])) {
            $tagIds[] = $filters['tag_id'];
        }
        if (!empty($filters['tags'])) {
            $tagIds = array_merge(
                $tagIds,
                array_filter(array_map('trim', explode(',', (string) $filters['tags'])))
            );
        }
        $tagIds = array_values(array_unique(array_filter($tagIds)));
        if (!empty($tagIds)) {
            foreach ($tagIds as $tagId) {
                $query->whereHas('audioTags', fn ($q) => $q->where('audio_tags.id', $tagId));
            }
        }

        $topicIds = [];
        if (!empty($filters['topic_id'])) {
            $topicIds[] = $filters['topic_id'];
        }
        if (!empty($filters['topics'])) {
            $topicIds = array_merge(
                $topicIds,
                array_filter(array_map('trim', explode(',', (string) $filters['topics'])))
            );
        }
        $topicIds = array_values(array_unique(array_filter($topicIds)));
        if (!empty($topicIds)) {
            foreach ($topicIds as $topicId) {
                $query->whereHas('audioTopics', fn ($q) => $q->where('audio_topics.id', $topicId));
            }
        }

        if (!empty($filters['search'])) {
            $term = trim((string) $filters['search']);
            $like = '%' . $term . '%';
            $query->where(function ($q) use ($like) {
                $q->where('title', 'like', $like)
                    ->orWhere('description', 'like', $like);
            });
        }


        return $query->orderBy('created_at', 'desc')->paginate(15);
    }

    public function store(string $userId, array $data, bool $fromCms = false): Audio
    {
        return DB::transaction(function () use ($userId, $data, $fromCms) {
            $user = User::find($userId);
            $autoApprove = self::shouldAutoApproveUploader($user, $fromCms);

            $audio = Audio::create([
                'id'                  => $data['id'] ?? (string) Str::uuid(),
                'title'               => $data['title'],
                'description'         => $data['description'] ?? null,
                'audio_public_id'     => $data['audio_public_id'] ?? null,
                'thumbnail_public_id' => $data['thumbnail_public_id'] ?? null,
                'duration'            => $data['duration'] ?? null,
                'category_id'         => $data['category_id'] ?? null,
                'difficulty_id'       => $data['difficulty_id'] ?? null,
                'audio_source_id'     => $data['audio_source_id'] ?? null,
                'user_id'             => $userId,
                'status'              => $autoApprove ? 'approved' : 'pending',
                'approved_by'         => $autoApprove ? $userId : null,
                'is_enabled'          => false,
            ]);


            $scriptContent = $data['transcript_text'] ?? "";
            if (!empty($scriptContent)) {
                $script = AudioScript::create([
                    'audio_id' => $audio->id,
                    'content' => $scriptContent,
                    'status' => 'draft',
                ]);
                $audio->update(['current_script_id' => $script->id]);


                if ($audio->status === 'approved') {
                    app(\App\Services\Audio\AudioPublishService::class)->generateDraftSnapshot($audio);
                }
            }

            return $audio;
        });
    }


    public static function shouldAutoApproveUploader(?User $user, bool $fromCms = false): bool
    {
        if ($user === null) {
            return false;
        }

        if ($fromCms) {
            return true;
        }

        if ($user->isAdmin() || $user->isMod()) {
            return true;
        }

        $cms = app(CmsPermissionService::class);

        return $cms->userCan($user, $cms->permissionName('audios', 'approve'));
    }

    public function updateModel(Audio $audio, array $data): Audio
    {
        return DB::transaction(function () use ($audio, $data) {
            $audioData = collect($data)->except(['transcript_text', 'lyrics'])->toArray();
            if (!empty($audioData)) {
                $audio->update($audioData);
            }


            if (isset($data['transcript_text'])) {
                $script = AudioScript::create([
                    'audio_id' => $audio->id,
                    'content' => $data['transcript_text'],
                    'status' => 'draft',
                ]);
                $audio->update(['current_script_id' => $script->id]);
            }

            return $audio->refresh();
        });
    }

    public function getDetail(string $id, array $includes = [], ?string $userId = null): Audio
    {
        $includes = array_unique(array_merge($includes, [
            'currentSnapshot.lines',
            'currentSnapshot.clozeExercises',
            'currentSnapshot.createdByUser',
            'currentSnapshot.publishedByUser',
            'user.roles',
            'audioSource',
            'audioCategory',
            'audioTags',
            'audioTopics',
        ]));
        $audio = Audio::where('status', 'approved')
            ->where('is_enabled', true)
            ->whereNotNull('current_snapshot_id')
            ->with($includes)
            ->findOrFail($id);

        if ($userId !== null) {
            $pinnedExercise = app(ClozeExerciseResolver::class)->findPinnedDraftExercise($userId, $audio);
            if ($pinnedExercise !== null) {
                $pinnedExercise->loadMissing(['audioSnapshot.lines', 'audioSnapshot.clozeExercises']);
                if ($pinnedExercise->audioSnapshot) {
                    $audio->setRelation('dictationSnapshot', $pinnedExercise->audioSnapshot);
                    $audio->setRelation('dictationExercise', $pinnedExercise);
                }
            }
        }

        return $audio;
    }

    public static function ensureEnabled($audioId): void
    {
        $audio = Audio::find($audioId);
        if (!$audio || !$audio->is_enabled) {
            throw new \Illuminate\Auth\Access\AuthorizationException('Hệ thống từ chối: Âm thanh đang tắt hoặc không khả dụng.');
        }
    }
}
