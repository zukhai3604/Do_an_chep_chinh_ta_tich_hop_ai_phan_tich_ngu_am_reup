<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('ALTER TABLE audios ADD CONSTRAINT chk_audios_duration_nonneg CHECK (duration IS NULL OR duration >= 0)');

        DB::statement("ALTER TABLE user_cloze_progress ADD CONSTRAINT chk_user_cloze_progress_level CHECK (level IS NULL OR level IN ('easy', 'hard'))");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('ALTER TABLE audios DROP CHECK chk_audios_duration_nonneg');
        DB::statement('ALTER TABLE user_cloze_progress DROP CHECK chk_user_cloze_progress_level');
    }
};
