<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seo_focus_keywords', function (Blueprint $table) {
            $table->json('synonyms')->nullable();
            $table->boolean('important')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('seo_focus_keywords', function (Blueprint $table) {
            $table->dropColumn(['synonyms', 'important']);
        });
    }
};
