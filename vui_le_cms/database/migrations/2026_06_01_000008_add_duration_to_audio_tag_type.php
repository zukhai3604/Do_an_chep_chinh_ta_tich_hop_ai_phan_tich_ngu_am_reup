<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            "ALTER TABLE audio_tags MODIFY COLUMN type ENUM('accent', 'speed', 'grammar', 'exam', 'mood', 'duration', 'other') NOT NULL DEFAULT 'other'"
        );
    }

    public function down(): void
    {
        DB::table('audio_tags')->where('type', 'duration')->update(['type' => 'other']);

        DB::statement(
            "ALTER TABLE audio_tags MODIFY COLUMN type ENUM('accent', 'speed', 'grammar', 'exam', 'mood', 'other') NOT NULL DEFAULT 'other'"
        );
    }
};
