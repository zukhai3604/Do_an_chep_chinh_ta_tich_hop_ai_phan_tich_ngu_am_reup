<?php

namespace Database\Seeders;

use App\Models\AudioCategory;
use App\Models\AudioDifficulty;
use App\Models\AudioSource;
use App\Models\AudioTag;
use App\Models\AudioTopic;
use Illuminate\Database\Seeder;


class MetadataSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['name' => 'Dễ', 'level' => 1],
            ['name' => 'Khó', 'level' => 2],
        ] as $difficulty) {
            AudioDifficulty::firstOrCreate(
                ['name' => $difficulty['name']],
                ['level' => $difficulty['level']],
            );
        }

        foreach ([
            'Tin tức',
            'Hội thoại',
            'Phỏng vấn',
            'Podcast',
            'Bài phát biểu',
        ] as $categoryName) {
            AudioCategory::firstOrCreate(['name' => $categoryName]);
        }

        foreach ([
            ['name' => 'BBC Learning English', 'slug' => 'bbc-learning-english'],
            ['name' => 'VOA Learning English', 'slug' => 'voa-learning-english'],
            ['name' => 'TED Talks', 'slug' => 'ted-talks'],
            ['name' => 'VuiLe Original', 'slug' => 'vuile-original'],
        ] as $source) {
            AudioSource::firstOrCreate(
                ['slug' => $source['slug']],
                ['name' => $source['name']],
            );
        }

        $topics = [
            ['name' => 'Kinh doanh', 'color_hex' => '#0d9488'],
            ['name' => 'Công nghệ', 'color_hex' => '#6366f1'],
            ['name' => 'Khoa học', 'color_hex' => '#0891b2'],
            ['name' => 'Du lịch', 'color_hex' => '#d97706'],
            ['name' => 'Đời sống', 'color_hex' => '#be185d'],
        ];

        foreach ($topics as $index => $topic) {
            AudioTopic::firstOrCreate(
                ['name' => $topic['name']],
                [
                    'color_hex' => $topic['color_hex'],
                    'is_active' => true,
                    'sort_order' => $index + 1,
                ],
            );
        }

        $tags = [
            ['name' => 'Giọng Anh', 'type' => AudioTag::TYPE_ACCENT, 'sort_order' => 1],
            ['name' => 'Giọng Mỹ', 'type' => AudioTag::TYPE_ACCENT, 'sort_order' => 2],
            ['name' => 'TOEIC', 'type' => AudioTag::TYPE_EXAM, 'sort_order' => 1],
            ['name' => 'IELTS', 'type' => AudioTag::TYPE_EXAM, 'sort_order' => 2],
            ['name' => 'Chậm', 'type' => AudioTag::TYPE_SPEED, 'sort_order' => 1],
            ['name' => 'Bình thường', 'type' => AudioTag::TYPE_SPEED, 'sort_order' => 2],
            ['name' => 'Dưới 5 phút', 'type' => AudioTag::TYPE_DURATION, 'sort_order' => 1],
            ['name' => '5–15 phút', 'type' => AudioTag::TYPE_DURATION, 'sort_order' => 2],
            ['name' => 'Trên 15 phút', 'type' => AudioTag::TYPE_DURATION, 'sort_order' => 3],
        ];

        foreach ($tags as $tag) {
            AudioTag::firstOrCreate(
                ['name' => $tag['name'], 'type' => $tag['type']],
                [
                    'sort_order' => $tag['sort_order'],
                    'is_active' => true,
                ],
            );
        }

        $this->command?->info('MetadataSeeder: độ khó, thể loại, nguồn, chủ đề, thẻ lọc đã sẵn sàng.');
    }
}
