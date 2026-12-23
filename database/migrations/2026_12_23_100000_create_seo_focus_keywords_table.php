<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_focus_keywords', function (Blueprint $table) {
            $table->id();
            $table->string('model_type', 191);
            $table->string('model_id', 36); // numeric ids, UUIDs and ULIDs
            $table->string('locale', 10);
            $table->string('keyword', 120);
            // Normalized copy, so spelling variants are found as duplicates
            $table->string('keyword_key', 120);
            $table->timestamps();

            $table->unique(['model_type', 'model_id', 'locale'], 'seo_focus_keywords_model_unique');
            $table->index(['keyword_key', 'locale']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_focus_keywords');
    }
};
