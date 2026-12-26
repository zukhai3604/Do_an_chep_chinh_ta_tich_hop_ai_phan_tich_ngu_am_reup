<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('user_leaderboard_snapshots');

        if (Schema::hasColumn('users', 'app_authentication_secret')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn([
                    'app_authentication_secret',
                    'app_authentication_recovery_codes',
                ]);
            });
        }

        $attemptColumns = array_filter([
            Schema::hasColumn('cloze_attempts', 'points_awarded') ? 'points_awarded' : null,
            Schema::hasColumn('cloze_attempts', 'vp_formula_snapshot') ? 'vp_formula_snapshot' : null,
        ]);

        if ($attemptColumns !== []) {
            Schema::table('cloze_attempts', function (Blueprint $table) use ($attemptColumns) {
                $table->dropColumn(array_values($attemptColumns));
            });
        }

        $exerciseColumns = array_filter([
            Schema::hasColumn('cloze_exercises', 'point_multiplier') ? 'point_multiplier' : null,
            Schema::hasColumn('cloze_exercises', 'bonus_points') ? 'bonus_points' : null,
            Schema::hasColumn('cloze_exercises', 'vp_configured_at') ? 'vp_configured_at' : null,
        ]);

        if ($exerciseColumns !== []) {
            Schema::table('cloze_exercises', function (Blueprint $table) use ($exerciseColumns) {
                $table->dropColumn(array_values($exerciseColumns));
            });
        }
    }

    public function down(): void
    {
        Schema::table('cloze_exercises', function (Blueprint $table) {
            if (! Schema::hasColumn('cloze_exercises', 'point_multiplier')) {
                $table->decimal('point_multiplier', 4, 2)->default(1.00)->after('total_attempts');
            }
            if (! Schema::hasColumn('cloze_exercises', 'bonus_points')) {
                $table->unsignedSmallInteger('bonus_points')->default(0)->after('point_multiplier');
            }
            if (! Schema::hasColumn('cloze_exercises', 'vp_configured_at')) {
                $table->timestamp('vp_configured_at')->nullable()->after('bonus_points');
            }
        });

        Schema::table('cloze_attempts', function (Blueprint $table) {
            if (! Schema::hasColumn('cloze_attempts', 'points_awarded')) {
                $table->unsignedSmallInteger('points_awarded')->nullable()->after('completed_at');
            }
            if (! Schema::hasColumn('cloze_attempts', 'vp_formula_snapshot')) {
                $table->json('vp_formula_snapshot')->nullable()->after('points_awarded');
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'app_authentication_secret')) {
                $table->text('app_authentication_secret')->nullable()->after('password');
            }
            if (! Schema::hasColumn('users', 'app_authentication_recovery_codes')) {
                $table->text('app_authentication_recovery_codes')->nullable()->after('app_authentication_secret');
            }
        });

        if (! Schema::hasTable('user_leaderboard_snapshots')) {
            Schema::create('user_leaderboard_snapshots', function (Blueprint $table) {
                $table->id();
                $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
                $table->string('metric', 32);
                $table->string('period_key', 16);
                $table->unsignedInteger('rank');
                $table->unsignedInteger('score')->default(0);
                $table->string('user_name');
                $table->string('user_avatar_public_id')->nullable();
                $table->string('user_avatar_url')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamp('computed_at');
                $table->timestamps();

                $table->unique(['metric', 'period_key', 'user_id'], 'uls_metric_period_user_unique');
                $table->index(['metric', 'period_key', 'rank'], 'uls_metric_period_rank_index');
                $table->index(['user_id', 'metric', 'period_key'], 'uls_user_metric_period_index');
            });
        }
    }
};
