<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_meta', function (Blueprint $table) {
            $table->id();
            $table->string('model_type', 191);
            $table->string('model_id', 36);
            $table->string('locale', 10);
            $table->string('title')->nullable();
            $table->text('canonical')->nullable();
            $table->boolean('noindex')->default(false);
            $table->timestamps();

            $table->unique(['model_type', 'model_id', 'locale'], 'seo_meta_model_unique');
        });

        Schema::create('seo_redirects', function (Blueprint $table) {
            $table->id();
            // Hashes are exact, unlike database collations that can treat similar Arabic letters as equal
            $table->char('from_hash', 64)->unique();
            $table->char('to_hash', 64)->index();
            $table->text('from_path');
            $table->text('to_path');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_redirects');
        Schema::dropIfExists('seo_meta');
    }
};
