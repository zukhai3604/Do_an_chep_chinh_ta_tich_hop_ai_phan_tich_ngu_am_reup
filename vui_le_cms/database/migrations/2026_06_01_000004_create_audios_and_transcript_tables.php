<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audios', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('title');
            $table->text('description')->nullable();
            $table->foreignUuid('difficulty_id')->nullable()->constrained('audio_difficulties')->nullOnDelete();
            $table->foreignUuid('category_id')->nullable()->constrained('audio_categories')->nullOnDelete();
            $table->foreignUuid('audio_source_id')->nullable()->constrained('audio_sources')->nullOnDelete();
            $table->string('audio_public_id')->nullable();
            $table->string('thumbnail_public_id')->nullable();
            $table->uuid('current_script_id')->nullable()->index();
            $table->uuid('current_snapshot_id')->nullable()->index();
            $table->enum('transcript_status', ['none', 'pending', 'processing', 'completed', 'failed'])->default('none');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->boolean('is_enabled')->default(true)->index();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('rejection_reason')->nullable();
            $table->text('uploader_note')->nullable();
            $table->integer('duration')->nullable();
            $table->unsignedInteger('total_views')->default(0);
            $table->unsignedInteger('total_plays')->default(0);
            $table->unsignedInteger('total_completions')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index('transcript_status');
            $table->index('status');
        });

        Schema::create('audio_scripts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('audio_id')->constrained('audios')->cascadeOnDelete();
            $table->text('content')->comment('Raw transcript text');
            $table->json('tokens')->nullable()->comment('Pre-computed tokens for editor UI');
            $table->string('status')->default('draft')->comment('draft, reviewed, approved');
            $table->integer('version')->default(1);
            $table->uuid('creator_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('audio_snapshots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('audio_id')->constrained('audios')->cascadeOnDelete();
            $table->longText('transcript_text');
            $table->json('tokens');
            $table->integer('version')->default(1);
            $table->foreignUuid('parent_snapshot_id')->nullable()->constrained('audio_snapshots')->nullOnDelete();
            $table->string('status', 50)->default('draft')->index();
            $table->boolean('is_verified')->default(true);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('audio_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('audio_snapshot_id')->constrained('audio_snapshots')->cascadeOnDelete();
            $table->integer('snapshot_version')->nullable()->index();
            $table->integer('start_time_ms');
            $table->integer('end_time_ms');
            $table->text('text');
            $table->integer('order_index');
            $table->integer('start_index')->nullable();
            $table->integer('end_index')->nullable();
            $table->timestamps();

            $table->index(['audio_snapshot_id', 'order_index']);
        });

        Schema::create('audio_tag_items', function (Blueprint $table) {
            $table->foreignUuid('audio_id')->constrained('audios')->cascadeOnDelete();
            $table->foreignUuid('tag_id')->constrained('audio_tags')->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['audio_id', 'tag_id']);
            $table->index(['tag_id', 'audio_id'], 'audio_tag_items_tag_audio_index');
        });

        Schema::create('audio_topic_items', function (Blueprint $table) {
            $table->foreignUuid('audio_id')->constrained('audios')->cascadeOnDelete();
            $table->foreignUuid('topic_id')->constrained('audio_topics')->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['audio_id', 'topic_id']);
            $table->index(['topic_id', 'audio_id'], 'audio_topic_items_topic_audio_index');
        });

        Schema::create('whisper_jobs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('audio_id')->constrained('audios')->cascadeOnDelete();
            $table->foreignUuid('audio_snapshot_id')->nullable()->constrained('audio_snapshots')->nullOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('job_id')->index();
            $table->string('status')->default('pending');
            $table->string('model_used')->nullable();
            $table->string('language')->nullable();
            $table->longText('output_text')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whisper_jobs');
        Schema::dropIfExists('audio_topic_items');
        Schema::dropIfExists('audio_tag_items');
        Schema::dropIfExists('audio_lines');
        Schema::dropIfExists('audio_snapshots');
        Schema::dropIfExists('audio_scripts');
        Schema::dropIfExists('audios');
    }
};
