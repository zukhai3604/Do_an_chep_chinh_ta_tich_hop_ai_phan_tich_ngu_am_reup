<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whisper_jobs', function (Blueprint $table) {
            $table->dropColumn(['language', 'output_text']);
        });
    }

    public function down(): void
    {
        Schema::table('whisper_jobs', function (Blueprint $table) {
            $table->string('language')->nullable()->after('model_used');
            $table->longText('output_text')->nullable()->after('language');
        });
    }
};
