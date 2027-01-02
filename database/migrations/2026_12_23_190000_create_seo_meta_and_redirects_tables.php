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

        // The app has redirects of its own in a table with this name: leave it alone.
        // The package's redirects feature is off by default and cannot be used in such an app.
        if (Schema::hasTable('seo_redirects')) {
            return;
        }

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
        // Only our own table has to_hash
        if (Schema::hasColumn('seo_redirects', 'to_hash')) {
            Schema::drop('seo_redirects');
        }

        Schema::dropIfExists('seo_meta');
    }
};
