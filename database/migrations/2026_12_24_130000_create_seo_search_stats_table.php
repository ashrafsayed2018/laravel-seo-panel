<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_search_stats', function (Blueprint $table) {
            $table->id();
            $table->char('path_hash', 64)->unique();
            $table->text('path');
            $table->unsignedInteger('clicks');
            $table->unsignedInteger('impressions');
            $table->float('position');
            $table->json('queries');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_search_stats');
    }
};
