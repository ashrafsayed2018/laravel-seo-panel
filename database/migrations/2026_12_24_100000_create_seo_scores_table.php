<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_scores', function (Blueprint $table) {
            $table->id();
            $table->string('model_type', 191);
            $table->string('model_id', 36);
            $table->string('locale', 10);
            $table->unsignedTinyInteger('score')->index();
            $table->unsignedTinyInteger('readability')->nullable();
            $table->unsignedTinyInteger('ruleset');
            $table->json('issues'); // ids of scored checks that are not good
            $table->timestamps();

            $table->unique(['model_type', 'model_id', 'locale'], 'seo_scores_model_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_scores');
    }
};
