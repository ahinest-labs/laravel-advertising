<?php

namespace Ahinest\LaravelAdvertising\Tests;

use Ahinest\LaravelAdvertising\Models\Category;
use Ahinest\LaravelAdvertising\Models\Resource;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;

class ResourceFileTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['advertising.disk' => 'public', 'advertising.path' => 'advertising']);
        Storage::fake('public');
        $this->seed(\Ahinest\LaravelAdvertising\Database\Seeders\AdvertisingCategorySeeder::class);
    }

    public function test_image_replacement_and_permanent_deletion_manage_files(): void
    {
        $image = UploadedFile::fake()->create('banner.png', 12, 'image/png');
        $request = Request::create('/', 'POST', [
            'category' => Category::whereCode('IE')->firstOrFail()->id,
        ], [], ['image' => $image]);
        $resource = $this->actions->createResource($request)->data;
        $firstPath = $resource->path;
        $this->assertStringStartsWith('advertising/', $firstPath);
        $this->assertSame(12 * 1024, $resource->size);
        Storage::disk('public')->assertExists($firstPath);

        $replacement = UploadedFile::fake()->create('new.jpg', 6, 'image/jpeg');
        $updated = $this->actions->updateResource($resource, ['file' => $replacement])->data;
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($updated->path);

        $this->actions->deleteResourceById($updated->id);
        Storage::disk('public')->assertExists($updated->path);
        $deleted = $this->actions->deleteResourceById($updated->id, force: true, trashed: true);
        $this->assertSame(204, $deleted->status);
        $this->assertDatabaseMissing($updated->getTable(), ['id' => $updated->id]);
        Storage::disk('public')->assertMissing($updated->path);
    }

    public function test_video_upload_accepts_configured_extension_case_insensitively(): void
    {
        $result = $this->actions->createResource([
            'category_id' => Category::whereCode('IV')->firstOrFail()->id,
            'video' => UploadedFile::fake()->create('clip.MP4', 20, 'video/mp4'),
        ]);
        $this->assertSame(201, $result->status);
        Storage::disk('public')->assertExists($result->data->path);
    }

    public static function invalidFiles(): array
    {
        return [
            'unknown category' => ['XX', 'image.png', 'image/png'],
            'video as image' => ['IB', 'image.jpg', 'video/mp4'],
            'image as video' => ['IV', 'clip.mp4', 'image/png'],
            'unsupported extension' => ['IV', 'clip.flv', 'video/x-flv'],
        ];
    }

    #[DataProvider('invalidFiles')]
    public function test_invalid_files_are_rejected_before_storage(string $code, string $name, string $mime): void
    {
        $response = $this->actions->createResource([
            'category' => Category::whereCode($code)->value('id'),
            'file' => UploadedFile::fake()->create($name, 5, $mime),
        ], 'api');
        $this->assertSame(422, $response->getStatusCode());
        $this->assertFalse($response->getData()->success);
        $this->assertSame(0, Resource::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_failed_pivot_sync_rolls_back_the_resource_and_removes_the_upload(): void
    {
        $response = $this->actions->createResource([
            'category' => Category::whereCode('IB')->firstOrFail()->id,
            'image' => UploadedFile::fake()->create('image.png', 5, 'image/png'),
            'containers' => [999],
        ]);
        $this->assertSame(500, $response->status);
        $this->assertSame(0, Resource::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }
}
