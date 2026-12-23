<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_not_found', function (Blueprint $table) {
            $table->id();
            $table->char('path_hash', 64)->unique();
            $table->text('path');
            $table->unsignedInteger('hits')->default(1)->index();
            $table->text('referer')->nullable();
            $table->timestamp('last_seen_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_not_found');
    }
};
