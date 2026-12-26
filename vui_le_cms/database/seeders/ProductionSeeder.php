<?php

namespace Database\Seeders;

use App\Models\Audio;
use App\Models\AudioLine;
use App\Models\AudioSnapshot;
use App\Models\Banner;
use App\Models\ClozeAttempt;
use App\Models\ClozeExercise;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\CmsPermissionService;
use App\Services\User\UsernameService;
use Illuminate\Database\Seeder;


class ProductionSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::firstOrCreate(
            ['email' => 'admin@vuile.com'],
            [
                'name' => 'Admin User',
                'password' => bcrypt('password'),
            ]
        );
        app(UsernameService::class)->assignGenerated($admin);

        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        if (! $admin->hasRole('admin')) {
            $admin->roles()->attach($adminRole->id);
        }

        $modRole = Role::firstOrCreate(['name' => 'mod', 'guard_name' => 'web']);
        app(CmsPermissionService::class)->syncToDatabase();

        $modPermissions = \App\Models\Permission::where(function ($query) {
            $query->where('name', 'like', '%_audios')
                ->orWhere('name', 'like', '%_playlists')
                ->orWhere('name', 'like', '%_cloze_exercises')
                ->orWhere('name', 'like', '%_comments');
        })->get();
        $modRole->permissions()->sync($modPermissions->pluck('id'));

        $student = User::firstOrCreate(
            ['email' => 'student@vuile.com'],
            [
                'name' => 'Student User',
                'password' => bcrypt('password'),
            ]
        );
        app(UsernameService::class)->assignGenerated($student);

        $this->call(MetadataSeeder::class);

        $defaultCategory = \App\Models\AudioCategory::where('slug', 'news')->first();
        $defaultDifficulty = \App\Models\AudioDifficulty::where('name', 'Dễ')->first();
        $defaultSource = \App\Models\AudioSource::where('slug', 'bbc-learning-english')->first();

        $audio = Audio::firstOrCreate(
            ['title' => 'Sample Audio for Refactoring'],
            [
                'audio_public_id' => 'sample-audio',
                'thumbnail_public_id' => 'sample-thumb',
                'status' => 'approved',
                'duration' => 60,
                'user_id' => $admin->id,
                'category_id' => $defaultCategory->id ?? null,
                'audio_source_id' => $defaultSource->id ?? null,
                'difficulty_id' => $defaultDifficulty->id ?? null,
            ]
        );

        $transcript = 'Hello world this is a sample transcript for architecture refactoring.';

        $words = explode(' ', $transcript);
        $tokensArr = [];
        $idsArr = [];
        foreach ($words as $index => $word) {
            $tokenId = 'w_'.$index;
            $tokensArr[] = [
                'id' => $tokenId,
                'word' => $word,
                'start_ms' => $index * 1000,
                'end_ms' => ($index * 1000) + 900,
            ];
            $idsArr[] = $tokenId;
        }

        $snapshot = AudioSnapshot::firstOrCreate(
            ['audio_id' => $audio->id, 'version' => 1],
            [
                'transcript_text' => $transcript,
                'tokens' => [
                    'o' => $words,
                    'ids' => $idsArr,
                    'details' => $tokensArr,
                ],
            ]
        );

        $audio->update(['current_snapshot_id' => $snapshot->id]);

        $linesData = [
            ['Hello world this is', 0, 4900],
            ['a sample transcript for', 5000, 8900],
            ['architecture refactoring.', 9000, 11000],
        ];

        foreach ($linesData as $index => $ld) {
            AudioLine::firstOrCreate(
                [
                    'audio_snapshot_id' => $snapshot->id,
                    'order_index' => $index + 1,
                ],
                [
                    'text' => $ld[0],
                    'start_time_ms' => $ld[1],
                    'end_time_ms' => $ld[2],
                    'start_index' => 0,
                    'end_index' => 5,
                ]
            );
        }

        $blankIds = ['w_1', 'w_6'];
        $cloze = ClozeExercise::firstOrCreate(
            ['audio_snapshot_id' => $snapshot->id],
            [
                'audio_id' => $audio->id,
                'snapshot_version' => 1,
                'frozen_tokens' => $tokensArr,
                'blank_map' => [
                    'easy' => $blankIds,
                    'hard' => $blankIds,
                ],
                'masked_text' => [
                    'easy' => 'Hello [blank] this is a [blank] transcript for architecture refactoring.',
                    'hard' => 'Hello [blank] this is a [blank] transcript for architecture refactoring.',
                ],
                'total_attempts' => 1,
                'creator_id' => $admin->id,
            ]
        );

        ClozeAttempt::firstOrCreate(
            ['cloze_exercise_id' => $cloze->id, 'user_id' => $student->id],
            [
                'audio_snapshot_id' => $snapshot->id,
                'level' => 'easy',
                'answers_json' => ['w_1' => 'world', 'w_6' => 'transcript'],
                'accuracy_score' => rand(60, 95),
                'completed_at' => now(),
            ]
        );

        Banner::firstOrCreate(
            ['title' => 'Chuỗi 1 ngày học tập!'],
            [
                'description' => 'Đừng bỏ lỡ bài học hôm nay nhé.',
                'image_public_id' => 'banners/default_streak.png',
                'link_url' => null,
                'link_type' => 'external',
                'link_id' => null,
                'sort_order' => 1,
                'is_active' => true,
            ]
        );

        $this->command?->info('ProductionSeeder: demo/staging data ready.');
    }
}
