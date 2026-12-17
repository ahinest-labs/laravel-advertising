<?php

namespace Ahinest\LaravelAdvertising\Tests;

use Ahinest\LaravelAdvertising\Models\Category;
use Ahinest\LaravelAdvertising\Responses\AdvertisingResponse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;

class AdvertisingActionsTest extends TestCase
{
    public static function records(): array
    {
        return [
            'category' => ['Category', ['name' => 'First', 'code' => 'A'], 'name'],
            'container' => ['Container', ['name' => 'First'], 'name'],
            'advertisement' => ['Advertisement', ['name' => 'First'], 'name'],
            'resource' => ['Resource', ['path' => 'first.png'], 'path'],
        ];
    }

    #[DataProvider('records')]
    public function test_crud_and_trash_lifecycle(string $type, array $attributes, string $field): void
    {
        $created = $this->actions->{"create$type"}($attributes);
        $this->assertInstanceOf(AdvertisingResponse::class, $created);
        $this->assertTrue($created->success);
        $this->assertSame(201, $created->status);
        $id = $created->data->id;
        $this->assertSame($attributes[$field], $this->actions->{"show$type"}($id)->data->$field);

        $change = [$field => 'Second'];
        $input = $type === 'Resource' ? Request::create('/', 'PATCH', $change) : $change;
        $updated = $this->actions->{"update{$type}ById"}($id, $input);
        $this->assertSame(200, $updated->status);
        $this->assertSame('Second', $created->data->fresh()->$field);
        if ($field === 'name') {
            $this->assertSame('second', $updated->data->slug);
        }

        $this->assertSame(204, $this->actions->{"delete{$type}ById"}($id)->status);
        $this->assertSoftDeleted($created->data);
        $this->assertSame(404, $this->actions->{"show$type"}($id)->status);
        $this->assertSame($id, $this->actions->{"showTrashed$type"}($id)->data->id);
        $this->assertTrue($this->actions->{"restore{$type}ById"}($id)->success);
        $this->assertSame($id, $this->actions->{"show$type"}($id)->data->id);
        $this->assertSame(404, $this->actions->{"restore{$type}ById"}($id)->status);
    }

    public function test_relationships_sync_only_when_supplied_and_empty_arrays_detach(): void
    {
        config(['advertising.relation_inputs.resource_containers' => 'slots']);
        $category = $this->actions->createCategory(['name' => 'Featured', 'code' => 'F'])->data;
        $first = $this->actions->createContainer(['name' => 'First'])->data;
        $resource = $this->actions->createResource([
            'category' => $category->id, 'path' => 'banner.jpg', 'slots' => [$first->id],
        ])->data;
        $this->assertSame([$resource->id], $category->resources->modelKeys());
        $this->assertTrue($resource->category->is($category));
        $this->assertSame([$first->id], $resource->containers->modelKeys());

        $ad = $this->actions->createAdvertisement(['name' => 'Home', 'containers' => [$first->id]])->data;
        $this->assertSame([$ad->id], $first->advertisements->modelKeys());
        $second = $this->actions->createContainer(['name' => 'Second', 'resources' => [$resource->id]])->data;
        $this->actions->updateAdvertisement($ad, ['containers' => [$second->id]]);
        $this->assertEmpty($first->fresh()->advertisements);
        $this->actions->updateContainer($second, ['name' => 'Renamed']);
        $nested = $this->actions->showAdvertisement($ad->id)->data->containers->sole();
        $this->assertSame('Renamed', $nested->name);
        $this->assertTrue($nested->resources->sole()->is($resource));

        $this->actions->updateResource($resource, ['slots' => [$second->id]]);
        $this->assertEmpty($first->fresh()->resources);
        $this->actions->updateContainer($second, ['resources' => [], 'advertisements' => []]);
        $this->assertDatabaseCount(config('advertising.tables.container_resource'), 0);
        $this->assertDatabaseCount(config('advertising.tables.advertisement_container'), 0);
    }

    public function test_bulk_restore_counts_only_trashed_ids(): void
    {
        $ids = [];
        foreach (['One', 'Two', 'Three'] as $name) {
            $ids[] = $this->actions->createContainer(['name' => $name])->data->id;
        }
        $this->actions->deleteContainerById($ids[0]);
        $this->actions->deleteContainerById($ids[1]);
        $this->assertSame([$ids[1], $ids[0]], $this->actions->indexTrashedContainers()->data->modelKeys());
        $this->assertSame(['restored' => 2], $this->actions->restoreMany('container', $ids)->data);
        $this->assertCount(3, $this->actions->indexContainers()->data);
        $this->assertSame(404, $this->actions->restoreMany('container', $ids)->status);
    }

    public function test_configured_model_aliases_fillable_and_serialized_schema(): void
    {
        config([
            'advertising.models.category' => CustomCategory::class,
            'advertising.input_map.category.label' => 'name',
        ]);
        $category = $this->actions->createCategory([
            'label' => 'Custom category', 'code' => 'C', 'id' => 900, 'slug' => 'override',
            'deleted_at' => now(), 'unknown' => true,
            'fields' => ['title:mandatory', 'alt', [], ['name' => 'hidden', 'visible' => false]],
        ])->data;
        $this->assertInstanceOf(CustomCategory::class, $category);
        $this->assertNotSame(900, $category->id);
        $this->assertFalse($category->trashed());
        $this->assertSame('custom-category', $category->slug);
        $this->assertSame([
            ['name' => 'title', 'required' => true, 'visible' => true],
            ['name' => 'alt', 'required' => false, 'visible' => true],
            ['name' => 'hidden', 'required' => false, 'visible' => false],
        ], $category->toArray()['fields_schema']);
        $this->assertSame([], (new Category())->fields_schema);
    }

    public function test_form_request_uses_only_validated_data_while_request_uses_all_input(): void
    {
        $input = ['path' => 'a.png', 'title' => 'Ignored by validator'];
        $form = FormRequest::create('/', 'POST', $input);
        $form->setValidator(Validator::make($input, ['path' => 'required|string']));
        $resource = $this->actions->createResource($form)->data;
        $this->assertSame('a.png', $resource->path);
        $this->assertNull($resource->title);
        $updated = $this->actions->updateResourceById($resource->id, Request::create('/', 'PATCH', $input));
        $this->assertSame($input['title'], $updated->data->title);
    }

    public function test_application_and_api_envelopes_and_status_codes(): void
    {
        $missing = $this->actions->showCategory(999);
        $this->assertSame([
            'success' => false, 'message' => 'Record not found.', 'data' => null, 'status' => 404,
        ], $missing->toArray());

        $input = ['name' => 'Image', 'code' => 'IB'];
        $created = $this->actions->createCategory($input, 'api');
        $this->assertInstanceOf(JsonResponse::class, $created);
        $this->assertSame(201, $created->getStatusCode());
        $json = $created->getData(true);
        $this->assertSame(['success', 'message', 'data'], array_keys($json));
        $this->assertTrue($json['success']);
        $this->assertSame('Category created.', $json['message']);
        $this->assertSame('IB', $json['data']['code']);
        $id = $json['data']['id'];
        $this->assertSame(200, $this->actions->indexCategories('api')->getStatusCode());
        $this->assertSame(500, $this->actions->createCategory($input, 'api')->getStatusCode());
        $invalid = $this->actions->updateCategoryById($id, ['id' => 88], 'api');
        $this->assertSame(422, $invalid->getStatusCode());
        $this->assertFalse($invalid->getData()->success);
        $this->assertNull($invalid->getData()->data);
        $this->assertSame(204, $this->actions->deleteCategoryById($id, false, 'api')->getStatusCode());
        $this->assertSame(404, $this->actions->showCategory($id, 'api')->getStatusCode());
    }
}

class CustomCategory extends Category
{
}
