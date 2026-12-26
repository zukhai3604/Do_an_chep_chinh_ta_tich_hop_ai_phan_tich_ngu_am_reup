<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cloze_exercises', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('audio_id')->constrained('audios')->cascadeOnDelete();
            $table->foreignUuid('audio_snapshot_id')->unique()->constrained('audio_snapshots')->cascadeOnDelete();
            $table->unsignedInteger('snapshot_version');
            $table->json('frozen_tokens')->nullable();
            $table->json('blank_map')->nullable();
            $table->json('masked_text')->nullable();
            $table->unsignedInteger('total_attempts')->default(0);
            $table->foreignUuid('creator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('cloze_attempts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('cloze_exercise_id')->constrained('cloze_exercises')->cascadeOnDelete();
            $table->foreignUuid('audio_snapshot_id')->constrained('audio_snapshots')->cascadeOnDelete();
            $table->string('level');
            $table->decimal('accuracy_score', 5, 2)->default(0);
            $table->json('wrong_indexes')->nullable();
            $table->json('answers_json')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('blank_stats_recorded_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'cloze_exercise_id']);
            $table->index('created_at');
            $table->index('level');
            $table->index(['completed_at', 'user_id'], 'cloze_attempts_completed_at_user_index');
        });

        Schema::create('cloze_blank_statistics', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('audio_id')->constrained('audios')->cascadeOnDelete();
            $table->foreignUuid('cloze_exercise_id')->constrained('cloze_exercises')->cascadeOnDelete();
            $table->unsignedSmallInteger('blank_index');
            $table->string('correct_answer', 100);
            $table->unsignedInteger('attempt_count')->default(0);
            $table->unsignedInteger('wrong_count')->default(0);
            $table->decimal('success_rate', 5, 2)->default(100);
            $table->timestamps();

            $table->unique(['cloze_exercise_id', 'blank_index']);
            $table->index('audio_id');
        });

        Schema::create('attempt_ai_feedbacks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('attempt_id')->constrained('cloze_attempts')->cascadeOnDelete();
            $table->json('analysis_json');
            $table->string('model', 50);
            $table->timestamps();

            $table->unique(['attempt_id', 'model']);
        });

        Schema::create('user_cloze_progress', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('exercise_id')->constrained('cloze_exercises')->cascadeOnDelete();
            $table->string('level')->nullable();
            $table->json('draft_answers')->nullable();
            $table->integer('current_blank_index')->default(0);
            $table->timestamp('started_at')->useCurrent();
            $table->timestamp('last_updated_at')->useCurrent()->useCurrentOnUpdate();
            $table->timestamps();

            $table->unique(['user_id', 'exercise_id']);
        });

        Schema::create('user_audio_progress', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('audio_id')->constrained('audios')->cascadeOnDelete();
            $table->integer('last_position_ms')->default(0);
            $table->boolean('is_completed')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'audio_id']);
            $table->index('updated_at');
        });

        Schema::create('user_learning_histories', function (Blueprint $table) {
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('audio_id')->constrained('audios')->cascadeOnDelete();
            $table->timestamp('last_listened_at')->nullable();
            $table->timestamp('last_attempted_at')->nullable();
            $table->timestamp('last_interacted_at');
            $table->timestamps();

            $table->primary(['user_id', 'audio_id']);
            $table->index(['user_id', 'last_interacted_at'], 'user_recent_idx');
            $table->index(['user_id', 'last_listened_at'], 'user_listened_idx');
            $table->index(['user_id', 'last_attempted_at'], 'user_attempted_idx');
        });

        Schema::create('user_favorite_audios', function (Blueprint $table) {
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('audio_id')->constrained('audios')->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['user_id', 'audio_id']);
        });

        Schema::create('user_daily_listening', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->date('activity_date');
            $table->unsignedInteger('listened_seconds')->default(0);
            $table->timestamp('qualified_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'activity_date']);
            $table->index('activity_date');
        });

        Schema::create('user_streaks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->integer('current_streak')->default(0);
            $table->integer('longest_streak')->default(0);
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_streaks');
        Schema::dropIfExists('user_daily_listening');
        Schema::dropIfExists('user_favorite_audios');
        Schema::dropIfExists('user_learning_histories');
        Schema::dropIfExists('user_audio_progress');
        Schema::dropIfExists('user_cloze_progress');
        Schema::dropIfExists('attempt_ai_feedbacks');
        Schema::dropIfExists('cloze_blank_statistics');
        Schema::dropIfExists('cloze_attempts');
        Schema::dropIfExists('cloze_exercises');
    }
};
