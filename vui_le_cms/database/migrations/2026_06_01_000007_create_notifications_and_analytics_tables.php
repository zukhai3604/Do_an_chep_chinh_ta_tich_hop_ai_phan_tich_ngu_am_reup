<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('banners', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('image_public_id')->nullable();
            $table->string('link_url')->nullable();
            $table->string('link_type')->nullable();
            $table->string('link_id')->nullable();
            $table->integer('sort_order')->default(0);
            $table->string('placement', 32)->default('homepage');
            $table->boolean('is_active')->default(true);
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->timestamps();

            $table->index(['placement', 'is_active', 'sort_order'], 'banners_placement_is_active_sort_order_index');
        });

        Schema::create('app_notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('title');
            $table->text('content');
            $table->string('type');
            $table->string('target_url')->nullable();
            $table->json('metadata')->nullable();
            $table->string('audience')->default('all');
            $table->string('delivery_channel', 20)->default('broadcast')->index();
            $table->json('recipient_user_ids')->nullable();
            $table->timestamps();
        });

        Schema::create('user_notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('notification_id')->constrained('app_notifications')->cascadeOnDelete();
            $table->boolean('is_read')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('user_device_tokens', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('token', 512);
            $table->string('platform', 20)->default('android');
            $table->timestamps();

            $table->unique(['user_id', 'token']);
            $table->index('token');
        });

        Schema::create('daily_analytics', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('audio_id')->nullable()->constrained('audios')->nullOnDelete();
            $table->date('date');
            $table->tinyInteger('hour')->nullable();
            $table->unsignedInteger('plays')->default(0);
            $table->unsignedInteger('unique_listeners')->default(0);
            $table->unsignedInteger('cloze_attempts')->default(0);
            $table->unsignedInteger('cloze_completions')->default(0);
            $table->unsignedInteger('unique_learners')->default(0);
            $table->unsignedInteger('attempt_count')->default(0);
            $table->unsignedInteger('total_accuracy_score')->default(0);
            $table->unsignedInteger('total_wrong_answers')->default(0);
            $table->unsignedInteger('retry_count')->default(0);
            $table->timestamps();

            $table->unique(['audio_id', 'date', 'hour']);
            $table->index('date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_analytics');
        Schema::dropIfExists('user_device_tokens');
        Schema::dropIfExists('user_notifications');
        Schema::dropIfExists('app_notifications');
        Schema::dropIfExists('banners');
    }
};
