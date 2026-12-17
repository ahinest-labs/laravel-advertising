<?php

namespace Ahinest\LaravelAdvertising\Tests;

use Ahinest\LaravelAdvertising\Models\Advertisement;
use Ahinest\LaravelAdvertising\Models\Category;
use Ahinest\LaravelAdvertising\Models\Container;
use Ahinest\LaravelAdvertising\Models\Resource;

class VisibilityTest extends TestCase
{
    public function test_filters_distinguish_permanent_active_and_expired_records(): void
    {
        $this->freezeTime();
        $category = Category::create(['name' => 'Wide Banner', 'code' => 'B']);
        Category::create(['name' => 'Video', 'code' => 'V']);
        $this->assertSame([$category->id], $this->actions->indexCategories(['name' => 'Wide'])->data->modelKeys());

        $permanent = Resource::create(['path' => 'a.jpg']);
        $future = $category->resources()->create(['path' => 'b.jpg', 'expires_at' => now()->addDay()]);
        $expired = $category->resources()->create(['path' => 'c.jpg', 'expires_at' => now()]);
        $container = Container::create(['name' => 'Header']);
        $container->resources()->attach([$permanent->id, $future->id]);

        $ids = fn (array $filters) => $this->actions->indexResources($filters)->data->modelKeys();
        $this->assertSame([$future->id, $permanent->id], $ids(['active' => true]));
        $this->assertSame([$expired->id], $ids(['expires_at' => 'expired']));
        $this->assertSame([$permanent->id], $ids(['expires_at' => null]));
        $this->assertSame([$future->id], $ids(['category' => $category->id, 'container_id' => $container->id]));
        $this->assertSame([$expired->id, $future->id, $permanent->id], $ids(['active' => false, 'id' => 999]));
    }

    public function test_public_endpoint_excludes_expired_and_trashed_records_and_deduplicates_resources(): void
    {
        $category = Category::create(['name' => 'Banner', 'code' => 'IB']);
        $visible = $category->resources()->create(['path' => 'visible.png', 'expires_at' => now()->addDay()]);
        $expired = Resource::create(['path' => 'expired.jpg', 'expires_at' => now()->subDay()]);
        $trashed = Resource::create(['path' => 'trashed.jpg']);
        $hidden = Resource::create(['path' => 'hidden.jpg']);
        $first = Container::create(['name' => 'Header']);
        $second = Container::create(['name' => 'Footer']);
        $old = Container::create(['name' => 'Old', 'expires_at' => now()->subDay()]);
        $first->resources()->attach([$visible->id, $expired->id, $trashed->id]);
        $second->resources()->attach($visible);
        $old->resources()->attach($hidden);
        $trashed->delete();

        $ad = Advertisement::create(['name' => 'Home Page']);
        $ad->containers()->attach([$first->id, $second->id, $old->id]);
        $this->getJson('/advertising/home-page')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $visible->id)
            ->assertJsonPath('data.0.category.code', 'IB')
            ->assertJsonStructure(['data' => [['url', 'category' => ['fields_schema']]]]);

        $ad->update(['expires_at' => now()->subDay()]);
        $this->getJson('/advertising/home-page')->assertNotFound();
        $this->getJson('/advertising/missing')->assertNotFound();
    }

    public function test_expire_soft_deletes_due_records_once(): void
    {
        $this->freezeTime();
        $due = [
            Resource::create(['path' => 'old.jpg', 'expires_at' => now()]),
            Container::create(['name' => 'Old', 'expires_at' => now()->subDay()]),
            Advertisement::create(['name' => 'Expired', 'expires_at' => now()->subHour()]),
        ];
        $active = Resource::create(['path' => 'active.jpg', 'expires_at' => now()->addDay()]);
        $permanent = Container::create(['name' => 'Permanent']);

        $this->artisan('advertising:expire')->expectsOutput('Expired records deleted: 3')->assertSuccessful();
        foreach ($due as $record) {
            $this->assertSoftDeleted($record);
        }
        $this->assertNotSoftDeleted($active);
        $this->assertNotSoftDeleted($permanent);
        $this->artisan('advertising:expire')->expectsOutput('Expired records deleted: 0')->assertSuccessful();
    }
}
