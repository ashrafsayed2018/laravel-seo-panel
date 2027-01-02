<?php

namespace Ashraf\SeoPanel\Tests\Feature;

use Ashraf\SeoPanel\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** An app can have its own redirects in a table with the package's name. */
class ExistingRedirectsTableTest extends TestCase
{
    private function migration(): object
    {
        return require __DIR__.'/../../database/migrations/2026_12_23_190000_create_seo_meta_and_redirects_tables.php';
    }

    public function test_a_table_of_the_app_is_left_alone(): void
    {
        $migration = $this->migration();
        $migration->down();
        $this->assertFalse(Schema::hasTable('seo_redirects'));

        Schema::create('seo_redirects', function (Blueprint $table) {
            $table->id();
            $table->string('from_path');
            $table->unsignedInteger('hits')->default(0);
        });
        DB::table('seo_redirects')->insert(['from_path' => '/old']);

        $migration->up();
        $this->assertTrue(Schema::hasTable('seo_meta'));
        $this->assertFalse(Schema::hasColumn('seo_redirects', 'to_hash'));
        $this->assertSame('/old', DB::table('seo_redirects')->value('from_path'));

        $migration->down();
        $this->assertFalse(Schema::hasTable('seo_meta'));
        $this->assertSame(1, DB::table('seo_redirects')->count());
    }

    public function test_without_such_a_table_the_package_makes_its_own(): void
    {
        $this->assertTrue(Schema::hasColumn('seo_redirects', 'to_hash'));
    }
}
