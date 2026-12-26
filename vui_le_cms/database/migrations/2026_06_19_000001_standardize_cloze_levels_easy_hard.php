<?php

use App\Models\ClozeExercise;
use App\Support\Cloze\ClozeLevel;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if ($this->constraintExists('user_cloze_progress', 'chk_user_cloze_progress_level')) {
            DB::statement('ALTER TABLE user_cloze_progress DROP CHECK chk_user_cloze_progress_level');
        }

        DB::table('user_cloze_progress')
            ->where('level', 'hint')
            ->update(['level' => ClozeLevel::EASY]);

        DB::table('cloze_attempts')
            ->where('level', 'hint')
            ->update(['level' => ClozeLevel::EASY]);

        ClozeExercise::query()->chunkById(100, function ($exercises): void {
            foreach ($exercises as $exercise) {
                $blankMap = ClozeLevel::normalizeBlankMap($exercise->blank_map ?? []);
                $maskedText = ClozeLevel::normalizeMaskedTextMap($exercise->masked_text ?? []);

                $exercise->forceFill([
                    'blank_map' => $blankMap,
                    'masked_text' => $maskedText,
                ])->saveQuietly();
            }
        });

        DB::statement(
            "ALTER TABLE user_cloze_progress ADD CONSTRAINT chk_user_cloze_progress_level CHECK (level IS NULL OR level IN ('easy', 'hard'))"
        );
    }

    public function down(): void
    {
        if ($this->constraintExists('user_cloze_progress', 'chk_user_cloze_progress_level')) {
            DB::statement('ALTER TABLE user_cloze_progress DROP CHECK chk_user_cloze_progress_level');
        }

        DB::table('user_cloze_progress')
            ->where('level', ClozeLevel::EASY)
            ->update(['level' => 'hint']);

        DB::table('cloze_attempts')
            ->where('level', ClozeLevel::EASY)
            ->update(['level' => 'hint']);

        ClozeExercise::query()->chunkById(100, function ($exercises): void {
            foreach ($exercises as $exercise) {
                $blankMap = $exercise->blank_map ?? [];
                if (isset($blankMap[ClozeLevel::EASY]) && ! isset($blankMap['hint'])) {
                    $blankMap['hint'] = $blankMap[ClozeLevel::EASY];
                    unset($blankMap[ClozeLevel::EASY]);
                }

                $maskedText = $exercise->masked_text ?? [];
                if (isset($maskedText[ClozeLevel::EASY]) && ! isset($maskedText['hint'])) {
                    $maskedText['hint'] = $maskedText[ClozeLevel::EASY];
                    unset($maskedText[ClozeLevel::EASY]);
                }

                $exercise->forceFill([
                    'blank_map' => $blankMap,
                    'masked_text' => $maskedText,
                ])->saveQuietly();
            }
        });

        DB::statement(
            "ALTER TABLE user_cloze_progress ADD CONSTRAINT chk_user_cloze_progress_level CHECK (level IS NULL OR level IN ('hint', 'hard'))"
        );
    }

    private function constraintExists(string $table, string $constraint): bool
    {
        $database = DB::getDatabaseName();

        $row = DB::selectOne(
            'SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND CONSTRAINT_NAME = ? LIMIT 1',
            [$database, $table, $constraint]
        );

        return $row !== null;
    }
};
