<?php

namespace Tests\Feature\Api;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use ProcessMaker\Models\Media;
use ProcessMaker\Models\ProcessRequest;
use ProcessMaker\Models\ProcessRequestToken;
use ProcessMaker\Models\TaskDraft;
use ProcessMaker\Models\User;
use Tests\Feature\Shared\RequestHelper;
use Tests\TestCase;

class FilesTest extends TestCase
{
    use RequestHelper;

    const API_TEST_URL = '/files';

    const STRUCTURE = [
        'id',
        'model_id',
        'model_type',
        'collection_name',
        'name',
        'file_name',
        'mime_type',
        'disk',
        'size',
        'manipulations',
        'custom_properties',
        'responsive_images',
        'order_column',
        'created_at',
        'updated_at',
    ];

    /**
     * Get a list of Files
     */
    public function testListFiles()
    {
        // We create a fake file to upload
        Storage::fake('public');
        $fileUpload = UploadedFile::fake()->create('my_test_file123.txt', 1);

        // We create a model (in this case a user) and associate to him the file
        $model = User::factory()->create();
        $model->addMedia($fileUpload)->toMediaCollection('local');

        // Basic listing assertions
        $response = $this->apiCall('GET', self::API_TEST_URL);

        // Validate the header status code
        $response->assertStatus(200);

        // Verify structure
        $response->assertJsonStructure([
            'data' => ['*' => self::STRUCTURE],
            'meta',
        ]);

        // Filtered listing assertions
        $response = $this->apiCall('GET', self::API_TEST_URL . '?filter=123');
        $response->assertStatus(200);
        $response->assertJsonStructure([
            'data' => ['*' => self::STRUCTURE],
            'meta',
        ]);

        // Filtered listing assertions when filter string is not found
        $response = $this->apiCall('GET', self::API_TEST_URL . '?filter=xyz9393');
        $response->assertStatus(200);
        $response->assertJsonStructure([
            'data' => [],
            'meta',
        ]);
    }

    /**
     * A file can be get successfully
     */
    public function testGetFile()
    {
        // We create a fake file to upload
        $testFileName = 'test.txt';
        Storage::fake('public');
        $fileUpload = UploadedFile::fake()->create($testFileName, 1);

        // We create a model (in this case a user) and associate to him the file
        $model = User::factory()->create();
        $addedMedia = $model->addMedia($fileUpload)->toMediaCollection('local');

        $response = $this->apiCall('GET', self::API_TEST_URL . '/' . $addedMedia->id . '/contents');

        // Validate the header status code
        $response->assertStatus(200);

        // Verify that a file with the fake file is downloaded
        $this->assertEquals($testFileName, $response->getFile()->getFileName());
    }

    /**
     * Upload a file and associate it to a model
     */
    public function testCreateFile()
    {
        // We create a fake file to upload
        Storage::fake('public');
        $fileUpload = UploadedFile::fake()->create('test.txt', 1);

        // In the data array add the file to upload
        $data = [
            'file' => $fileUpload,
        ];

        // We create a model (in this case a user) to whom the file will be associated
        $model = User::factory()->create();

        // Verify that if no model data is sent an error is returned
        $response = $this->apiCall('POST', self::API_TEST_URL, $data);
        $response->assertStatus(404);

        // Verify that if no model data is sent an error is returned
        $response = $this->apiCall('POST', self::API_TEST_URL . '?model=user&model_id=NonExistentId', $data);
        $response->assertStatus(404);

        $response = $this->apiCall('POST', self::API_TEST_URL . '?model=user&model_id=' . $model->id, $data);

        // Validate the header status code
        $response->assertStatus(200);

        // Validate that a file was created in the media directory
        $mediaObj = json_decode($response->getContent());
        Storage::disk('public')->assertExists($mediaObj->id . '/test.txt');
    }

    /**
     * Update a media with a new file
     */
    public function testUpdateFile()
    {
        // We create a fake file to upload
        Storage::fake('public');
        $fileUploadInsert = UploadedFile::fake()->create('insertedFile.txt', 1);
        $fileUploadUpdate = UploadedFile::fake()->create('updatedFile.txt', 2);

        // We create a model (in this case a user) to whom the file will be associated
        $model = User::factory()->create();
        $addedMedia = $model->addMedia($fileUploadInsert)->toMediaCollection('local');

        // In the data array add the file to update
        $data = [
            'file' => $fileUploadUpdate,
        ];

        $response = $this->apiCall('PUT', self::API_TEST_URL . '/' . $addedMedia->id, $data);

        // Validate the header status code
        $response->assertStatus(201);

        // Validate that the file was updated in the directory of the inserted media
        Storage::disk('public')->assertExists($addedMedia->id . '/updatedFile.txt');

        // Validate that the media table has been updated
        $updatedMediaModel = Media::find($addedMedia->id);
        $this->assertEquals('updatedFile.txt', $updatedMediaModel->file_name);
        $this->assertEquals('updatedFile', $updatedMediaModel->name);
    }

    /**
     * Remove a file and its model associations
     */
    public function testDestroyFile()
    {
        // We create a fake file to upload
        Storage::fake('public');
        $fileUpload = UploadedFile::fake()->create('test.txt', 1);

        // We create a model (in this case a user) and associate to him the file
        $model = User::factory()->create();
        $addedMedia = $model->addMedia($fileUpload)->toMediaCollection('local');

        $response = $this->apiCall('DELETE', self::API_TEST_URL . '/' . $addedMedia->id);

        // Validate the header status code
        $response->assertStatus(204);

        // Validate that the media file has been removed from the user
        $this->assertEquals(0, $model->getMedia()->count());
    }

    public function testUserWithoutPermission()
    {
        // We create a fake file to upload
        Storage::fake('public');
        $fileUpload = UploadedFile::fake()->create('my_test_file123.txt', 1);

        // We create a model (in this case a user) and associate to him the file
        $model = User::factory()->create();
        $model->addMedia($fileUpload)->toMediaCollection('local');

        //The call is done without an authenticated user so it should return 401
        $response = $this->actingAs(User::factory()->create())
                    ->json('GET', '/api/1.0' . self::API_TEST_URL, ['']);
        $response->assertStatus(401);
    }

    /**
     * Task assignees can download draft uploads through the authenticated files route.
     */
    public function testAssigneeCanDownloadTaskDraftFile()
    {
        Storage::fake('public');

        $assignee = User::factory()->create(['is_administrator' => false]);
        $stranger = User::factory()->create(['is_administrator' => false]);

        $processRequest = ProcessRequest::factory()->create();
        $task = ProcessRequestToken::factory()->create([
            'process_request_id' => $processRequest->id,
            'process_id' => $processRequest->process_id,
            'user_id' => $assignee->id,
            'status' => 'ACTIVE',
        ]);
        $draft = TaskDraft::factory()->create([
            'task_id' => $task->id,
            'data' => [],
        ]);

        $media = $draft
            ->addMedia(UploadedFile::fake()->create('draft.pdf', 1))
            ->withCustomProperties([
                'data_name' => 'upload',
                'parent_process_request_id' => $processRequest->id,
            ])
            ->toMediaCollection();

        $this->user = $assignee;
        $response = $this->apiCall('GET', self::API_TEST_URL . '/' . $media->id . '/contents');
        $response->assertStatus(200);

        $this->user = $stranger;
        $response = $this->apiCall('GET', self::API_TEST_URL . '/' . $media->id . '/contents');
        $response->assertStatus(403);
    }
}
