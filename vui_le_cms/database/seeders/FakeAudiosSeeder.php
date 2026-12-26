<?php

namespace Database\Seeders;

use App\Models\Audio;
use App\Models\AudioCategory;
use App\Models\AudioDifficulty;
use App\Models\AudioLine;
use App\Models\AudioScript;
use App\Models\AudioSnapshot;
use App\Models\AudioSource;
use App\Models\AudioTopic;
use App\Models\ClozeExercise;
use App\Models\Playlist;
use App\Models\User;
use Illuminate\Database\Seeder;

class FakeAudiosSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::where('email', 'admin@vuile.com')->first();
        if (!$admin) {
            $admin = User::first();
        }

        $categories = AudioCategory::all();
        $difficulties = AudioDifficulty::all();
        $sources = AudioSource::all();
        $topics = AudioTopic::all();

        // 1. Tạo danh sách 50 bài nghe dạng Dummy
        $sampleTitles = [
            'Daily Life English Conversations',
            'Business English Communication',
            'Travel English Tips and Vocabulary',
            'IELTS Listening Practice Test',
            'TOEFL Preparation Course',
            'English Pronunciation Guide',
            'Common Grammar Mistakes',
            'Idioms and Phrases in Action',
            'Listening to English News',
            'Interesting Science Facts',
            'World History Highlights',
            'Technology and Innovation Talks',
            'Psychology of Human Behavior',
            'Healthy Lifestyle Advice',
            'Exploring Global Cultures',
        ];

        $topicsData = [];
        for ($i = 1; $i <= 50; $i++) {
            $sampleTitle = $sampleTitles[($i - 1) % count($sampleTitles)];
            $title = "[DUMMY] $sampleTitle - Lesson #$i";
            
            $topicsData[] = [
                'title' => $title,
                'image' => 'https://picsum.photos/seed/dummy_' . $i . '/400/300',
                // Sử dụng xoay vòng 16 file âm thanh mẫu
                'audio' => 'https://www.soundhelix.com/examples/mp3/SoundHelix-Song-' . (($i % 16) + 1) . '.mp3',
                'transcript' => "This is a dummy listening lesson number $i. It contains dummy content for testing purposes. Please use another actual lesson. This text is automatically generated for graduation project verification.",
                'lines' => [
                    ["This is a dummy listening lesson number $i.", 0, 4000],
                    ["It contains dummy content for testing purposes.", 4100, 8000],
                    ["Please use another actual lesson.", 8100, 12000],
                    ["This text is automatically generated for graduation project verification.", 12100, 18000]
                ]
            ];
        }

        $this->command?->info('Đang seeding 50 bài nghe Dummy...');

        foreach ($topicsData as $data) {
            $audio = Audio::firstOrCreate(
                ['title' => $data['title']],
                [
                    'audio_public_id' => $data['audio'],
                    'thumbnail_public_id' => $data['image'],
                    'status' => 'approved',
                    'is_enabled' => true,
                    'duration' => 18,
                    'user_id' => $admin->id ?? null,
                    'category_id' => $categories->count() > 0 ? $categories->random()->id : null,
                    'audio_source_id' => $sources->count() > 0 ? $sources->random()->id : null,
                    'difficulty_id' => $difficulties->count() > 0 ? $difficulties->random()->id : null,
                ]
            );

            if ($topics->count() > 0) {
                $audio->audioTopics()->syncWithoutDetaching([$topics->random()->id]);
            }

            // Tạo AudioScript
            $script = AudioScript::firstOrCreate(
                ['audio_id' => $audio->id],
                [
                    'content' => $data['transcript'],
                    'creator_id' => $admin->id ?? null,
                ]
            );

            $audio->update(['current_script_id' => $script->id]);

            // Tạo AudioSnapshot
            $words = explode(' ', $data['transcript']);
            $tokensArr = [];
            $idsArr = [];
            foreach ($words as $index => $word) {
                $tokenId = 'w_' . $index;
                $tokensArr[] = [
                    'id' => $tokenId,
                    'word' => $word,
                    'start_ms' => $index * 800,
                    'end_ms' => ($index * 800) + 750,
                ];
                $idsArr[] = $tokenId;
            }

            $snapshot = AudioSnapshot::firstOrCreate(
                ['audio_id' => $audio->id, 'version' => 1],
                [
                    'transcript_text' => $data['transcript'],
                    'tokens' => [
                        'o' => $words,
                        'ids' => $idsArr,
                        'details' => $tokensArr,
                    ],
                ]
            );

            $audio->update(['current_snapshot_id' => $snapshot->id]);

            // Tạo AudioLines
            foreach ($data['lines'] as $index => $ld) {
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

            // Tạo ClozeExercise
            $blankIds = [];
            if (isset($idsArr[1])) {
                $blankIds[] = $idsArr[1];
            }
            if (isset($idsArr[4])) {
                $blankIds[] = $idsArr[4];
            }

            $easyWords = $words;
            if (isset($easyWords[1])) {
                $easyWords[1] = '[blank]';
            }
            if (isset($easyWords[4])) {
                $easyWords[4] = '[blank]';
            }
            $maskedText = implode(' ', $easyWords);

            ClozeExercise::firstOrCreate(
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
                        'easy' => $maskedText,
                        'hard' => $maskedText,
                    ],
                    'total_attempts' => 0,
                    'creator_id' => $admin->id ?? null,
                ]
            );
        }

        // 2. Tạo 5 Playlists dạng Dummy
        $playlistNames = [
            '[DUMMY] English for Beginners',
            '[DUMMY] Academic Listening Course',
            '[DUMMY] General English Conversations',
            '[DUMMY] Daily News Updates',
            '[DUMMY] Advanced Vocabulary Course'
        ];

        $playlistCovers = [
            'https://picsum.photos/seed/play1/400/400',
            'https://picsum.photos/seed/play2/400/400',
            'https://picsum.photos/seed/play3/400/400',
            'https://picsum.photos/seed/play4/400/400',
            'https://picsum.photos/seed/play5/400/400'
        ];

        $createdPlaylists = [];
        foreach ($playlistNames as $index => $pName) {
            $createdPlaylists[] = Playlist::firstOrCreate(
                ['name' => $pName],
                [
                    'user_id' => $admin->id ?? null,
                    'description' => "This is a dummy playlist for graduation defense testing. Contains mock lessons for $pName.",
                    'cover_public_id' => $playlistCovers[$index],
                    'is_public' => true,
                    'visibility' => 'public',
                    'type' => 'normal',
                    'total_audios' => 10,
                    'total_duration' => 180,
                    'total_views' => rand(10, 100),
                ]
            );
        }

        // 3. Phân phối 50 bài nghe vào 5 Playlists (mỗi playlist 10 bài)
        $allAudios = Audio::where('title', 'like', '[DUMMY]%')->get();
        foreach ($allAudios as $index => $audioRecord) {
            $playlistIndex = $index % count($createdPlaylists);
            $playlist = $createdPlaylists[$playlistIndex];
            
            $playlist->audios()->syncWithoutDetaching([
                $audioRecord->id => [
                    'order_index' => intval($index / count($createdPlaylists)) + 1,
                    'added_by' => $admin->id ?? null,
                ]
            ]);
        }

        $this->command?->info('FakeAudiosSeeder: 50 mock audios and 5 dummy playlists seeded successfully!');
    }
}
