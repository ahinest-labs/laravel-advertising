<?php

namespace Ahinest\LaravelAdvertising\Tests;

use Ahinest\LaravelAdvertising\LaravelAdvertisingServiceProvider;
use Ahinest\LaravelAdvertising\Models\Category;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\PackageManifest;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class PackageTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $disk = Storage::fake('publisher');
        $app->useConfigPath($disk->path('config'));
        $app->useAppPath($disk->path('app'));
    }

    public function test_laravel_discovers_the_provider_from_composer_metadata(): void
    {
        $disk = Storage::fake('discovery');
        $package = json_decode(file_get_contents(__DIR__.'/../composer.json'), true, 512, JSON_THROW_ON_ERROR);
        $disk->put('vendor/composer/installed.json', json_encode(['packages' => [$package]], JSON_THROW_ON_ERROR));
        $manifest = new PackageManifest(new Filesystem(), $disk->path(''), $disk->path('packages.php'));

        $this->assertSame([LaravelAdvertisingServiceProvider::class], $manifest->providers());
        $this->assertTrue($this->app->providerIsLoaded(LaravelAdvertisingServiceProvider::class));
        $this->assertSame('advertising/{advertisement}', app('router')->getRoutes()->getByName('advertising.show')->uri());
    }

    public function test_artisan_publishes_configuration_and_model_stubs(): void
    {
        $this->artisan('vendor:publish', ['--tag' => 'advertising-config'])->assertSuccessful();
        $this->artisan('vendor:publish', ['--tag' => 'advertising-models'])->assertSuccessful();
        $this->assertFileEquals(__DIR__.'/../config/advertising.php', config_path('advertising.php'));
        foreach (['Category', 'Resource', 'Container', 'Advertisement'] as $model) {
            $this->assertFileEquals(__DIR__."/../stubs/models/$model.php", app_path("Models/Advertising/$model.php"));
        }
    }

    public function test_migrations_roll_back_and_reapply_all_six_tables(): void
    {
        $tables = config('advertising.tables');
        $this->assertCount(6, $tables);
        foreach ($tables as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }

        $this->artisan('migrate:rollback')->assertSuccessful();
        foreach ($tables as $table) {
            $this->assertFalse(Schema::hasTable($table), $table);
        }

        $this->artisan('migrate')->assertSuccessful();
        foreach ($tables as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }
        $this->assertTrue(Schema::hasColumn($tables['categories'], 'description'));
    }

    public function test_seeding_updates_and_restores_categories_without_duplicates(): void
    {
        $this->artisan('advertising:seed-categories')->assertSuccessful();
        $ids = Category::orderBy('code')->pluck('id', 'code')->all();
        $this->assertSame(['IB', 'IE', 'IV'], array_keys($ids));
        Category::findOrFail($ids['IB'])->delete();
        Category::whereCode('IV')->update(['name' => 'Edited']);

        $this->artisan('advertising:seed-categories')->assertSuccessful();
        $this->assertSame(3, Category::withTrashed()->count());
        $this->assertSame($ids, Category::orderBy('code')->pluck('id', 'code')->all());
        $this->assertSame('Video publicitario', Category::findOrFail($ids['IV'])->name);
        $this->assertSame(['description'], Category::findOrFail($ids['IB'])->fields);
        $this->assertSame(['eyebrow', 'title', 'description', 'button_label', 'button_url'], Category::findOrFail($ids['IE'])->fields);
    }
}
