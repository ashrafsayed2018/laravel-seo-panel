<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seo_not_found', function (Blueprint $table) {
            $table->string('title')->nullable(); // of a page that was deleted
        });

        Schema::table('seo_scores', function (Blueprint $table) {
            $table->char('content_hash', 32)->nullable();
            $table->timestamp('content_changed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('seo_not_found', fn (Blueprint $table) => $table->dropColumn('title'));
        Schema::table('seo_scores', fn (Blueprint $table) => $table->dropColumn(['content_hash', 'content_changed_at']));
    }
};
