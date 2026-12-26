<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('playlists', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('cover_public_id')->nullable();
            $table->boolean('is_public')->default(false)->index();
            $table->enum('visibility', ['private', 'public', 'unlisted'])->default('private')->index();
            $table->enum('type', ['normal', 'system'])->default('normal')->index();
            $table->unsignedInteger('total_audios')->default(0);
            $table->unsignedInteger('total_duration')->default(0);
            $table->unsignedInteger('total_views')->default(0);
            $table->string('share_code')->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('playlist_audios', function (Blueprint $table) {
            $table->foreignUuid('playlist_id')->constrained('playlists')->cascadeOnDelete();
            $table->foreignUuid('audio_id')->constrained('audios')->cascadeOnDelete();
            $table->integer('order_index')->default(0);
            $table->foreignUuid('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->primary(['playlist_id', 'audio_id']);
            $table->index(['playlist_id', 'order_index'], 'playlist_audios_playlist_order_index');
        });

        Schema::create('user_playlist_histories', function (Blueprint $table) {
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('playlist_id')->constrained('playlists')->cascadeOnDelete();
            $table->unsignedInteger('play_count')->default(0);
            $table->timestamp('first_listened_at');
            $table->timestamp('last_listened_at');
            $table->timestamps();

            $table->primary(['user_id', 'playlist_id']);
            $table->index(['playlist_id', 'last_listened_at'], 'playlist_listener_recent_idx');
        });

        Schema::create('comments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('audio_id')->constrained('audios')->cascadeOnDelete();
            $table->text('content');
            $table->foreignUuid('parent_id')->nullable()->constrained('comments')->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('reportable_id');
            $table->string('reportable_type');
            $table->string('reason');
            $table->text('description')->nullable();
            $table->enum('status', ['pending', 'resolved', 'ignored'])->default('pending');
            $table->text('resolution_note')->nullable();
            $table->timestamps();

            $table->index(['reportable_id', 'reportable_type']);
        });

        Schema::create('suggestions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('content');
            $table->enum('status', ['open', 'in_progress', 'closed'])->default('open');
            $table->timestamps();
        });

        Schema::create('user_auth_providers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider_name');
            $table->string('provider_id');
            $table->timestamps();

            $table->unique(['provider_name', 'provider_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_auth_providers');
        Schema::dropIfExists('suggestions');
        Schema::dropIfExists('reports');
        Schema::dropIfExists('comments');
        Schema::dropIfExists('user_playlist_histories');
        Schema::dropIfExists('playlist_audios');
        Schema::dropIfExists('playlists');
    }
};
