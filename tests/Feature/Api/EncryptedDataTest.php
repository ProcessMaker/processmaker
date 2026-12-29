<?php

namespace Tests\Feature\Api;

use Faker\Factory as Faker;
use Illuminate\Support\Str;
use ProcessMaker\Cache\Screens\ScreenCacheFactory;
use ProcessMaker\Models\EncryptedData;
use ProcessMaker\Models\Process;
use ProcessMaker\Models\ProcessRequest;
use ProcessMaker\Models\ProcessRequestToken;
use ProcessMaker\Models\Screen;
use ProcessMaker\Models\TaskDraft;
use ProcessMaker\Models\User;
use Tests\Feature\Shared\RequestHelper;
use Tests\TestCase;

class EncryptedDataTest extends TestCase
{
    use RequestHelper;

    public function setUpClearCache()
    {
        $screenCache = ScreenCacheFactory::getScreenCache();
        $screenCache->clearCompiledAssets();
    }

    public function test_encrypt_text_ok()
    {
        // Initialize Faker
        $faker = Faker::create();

        // Prepare screen config
        $content = file_get_contents(__DIR__ . '/screens/test_encrypted_field.json');
        $content = str_replace('"9999999999"', $this->user->id, $content);
        $content = str_replace('"8888888888"', '', $content);
        $config = json_decode($content, true);

        // Create required dummy objects
        $screen = Screen::factory()->create(['config' => $config]);

        // Build data to send
        $data = [
            'field_name' => 'form_input_1',
            'plain_text' => $faker->sentence(),
            'screen_id' => $screen->id,
        ];

        // Call endpoint
        $response = $this->apiCall('POST', route('api.encrypted_data.encrypt_text'), $data);

        // Asserts
        $response->assertStatus(200);
        $this->assertTrue(Str::isUuid($response->content()));
    }

    public function test_encrypt_text_uuid()
    {
        // Initialize Faker
        $faker = Faker::create();

        // Prepare screen config
        $content = file_get_contents(__DIR__ . '/screens/test_encrypted_field.json');
        $content = str_replace('"9999999999"', $this->user->id, $content);
        $content = str_replace('"8888888888"', '', $content);
        $config = json_decode($content, true);

        // Create required dummy objects
        $screen = Screen::factory()->create(['config' => $config]);

        // Build data to send
        $data = [
            'field_name' => 'form_input_1',
            'plain_text' => $faker->sentence(),
            'screen_id' => $screen->id,
        ];

        // Call endpoint
        $response = $this->apiCall('POST', route('api.encrypted_data.encrypt_text'), $data);

        // Asserts
        $response->assertStatus(200);
        $uuid1 = $response->content();

        // The first time the record should be created
        $this->assertTrue(Str::isUuid($uuid1));

        // Build data to send
        $data = [
            'uuid' => $uuid1,
            'field_name' => 'form_input_1',
            'plain_text' => $faker->sentence(),
            'screen_id' => $screen->id,
        ];

        // Call endpoint
        $response = $this->apiCall('POST', route('api.encrypted_data.encrypt_text'), $data);

        // Asserts, the returned uuid should be the same that the previous beacuse only the data is updated
        $response->assertStatus(200);
        $uuid2 = $response->content();
        $this->assertEquals($uuid1, $uuid2);

        // Build data to send
        $data = [
            'uuid' => 'invalid_uuid',
            'field_name' => 'form_input_1',
            'plain_text' => $faker->sentence(),
            'screen_id' => $screen->id,
        ];

        // Call endpoint
        $response = $this->apiCall('POST', route('api.encrypted_data.encrypt_text'), $data);

        // Asserts, the returned status code should be 422 because is an invalid uuid
        $response->assertStatus(422);
    }

    public function test_encrypt_text_field_name_empty()
    {
        // Initialize Faker
        $faker = Faker::create();

        // Create required dummy objects
        $screen = Screen::factory()->create();

        // Build data to send
        $data = [
            'field_name' => '', // Empty
            'plain_text' => $faker->sentence(),
            'screen_id' => $screen->id,
        ];

        // Call endpoint
        $response = $this->apiCall('POST', route('api.encrypted_data.encrypt_text'), $data);

        // Asserts
        $response->assertStatus(422);
        $responseData = $response->json();
        $this->assertIsArray($responseData);
        $this->assertEquals($responseData['message'], 'The Field name field is required.');
        $this->assertIsArray($responseData['errors']);
    }

    public function test_encrypt_text_text_plain_empty()
    {
        // Initialize Faker
        $faker = Faker::create();

        // Create required dummy objects
        $screen = Screen::factory()->create();

        // Build data to send
        $data = [
            'field_name' => $faker->word(),
            'plain_text' => '', // Empty
            'screen_id' => $screen->id,
        ];

        // Call endpoint
        $response = $this->apiCall('POST', route('api.encrypted_data.encrypt_text'), $data);

        // Asserts
        $response->assertStatus(422);
        $responseData = $response->json();
        $this->assertIsArray($responseData);
        $this->assertEquals($responseData['message'], 'The Plain text field is required.');
        $this->assertIsArray($responseData['errors']);
    }

    public function test_encrypt_text_screen_id_not_found()
    {
        // Initialize Faker
        $faker = Faker::create();

        // Build data to send
        $data = [
            'field_name' => $faker->word(),
            'plain_text' => $faker->sentence(),
            'screen_id' => 9999999,
        ];

        // Call endpoint
        $response = $this->apiCall('POST', route('api.encrypted_data.encrypt_text'), $data);

        // Asserts
        $response->assertStatus(422);
        $responseData = $response->json();
        $this->assertIsArray($responseData);
        $this->assertEquals($responseData['message'], 'The selected Screen id is invalid.');
        $this->assertIsArray($responseData['errors']);
    }

    public function test_decrypt_text_ok_with_task_context()
    {
        $user = User::factory()->create();
        $screen = $this->encryptedScreenFor($user);
        $plainText = 'secret-value';
        $task = $this->taskFor($user, []);

        $uuid = $this->encryptAs($user, $screen, $plainText, $task);
        $task->processRequest->data = ['form_input_1' => $uuid];
        $task->processRequest->save();

        $response = $this->decryptAs($user, $screen, $uuid, $task);

        $response->assertStatus(200);
        $this->assertEquals($plainText, $response->content());
        $this->assertEquals($task->process_request_id, EncryptedData::where('uuid', $uuid)->value('request_id'));
    }

    public function test_decrypt_rejects_uuid_from_another_request()
    {
        $victim = User::factory()->create();
        $attacker = User::factory()->create();
        $victimScreen = $this->encryptedScreenFor($victim);
        $attackerScreen = $this->encryptedScreenFor($attacker);

        $victimTask = $this->taskFor($victim, []);
        $uuid = $this->encryptAs($victim, $victimScreen, 'victim-secret', $victimTask);
        $victimTask->processRequest->data = ['form_input_1' => $uuid];
        $victimTask->processRequest->save();

        $attackerTask = $this->taskFor($attacker, ['form_input_1' => 'attacker-own-value']);

        $response = $this->decryptAs($attacker, $attackerScreen, $uuid, $attackerTask);

        $response->assertStatus(422);
        $this->assertNotEquals('victim-secret', $response->content());
    }

    public function test_encrypt_overwrite_rejects_uuid_from_another_request()
    {
        $victim = User::factory()->create();
        $attacker = User::factory()->create();
        $victimScreen = $this->encryptedScreenFor($victim);
        $attackerScreen = $this->encryptedScreenFor($attacker);
        $faker = Faker::create();

        $victimTask = $this->taskFor($victim, []);
        $uuid = $this->encryptAs($victim, $victimScreen, 'victim-secret', $victimTask);
        $victimTask->processRequest->data = ['form_input_1' => $uuid];
        $victimTask->processRequest->save();

        $attackerTask = $this->taskFor($attacker, ['form_input_1' => $uuid]);

        $response = $this->actingAs($attacker, 'api')->json('POST', '/api/1.0/encrypted_data/encryptText', [
            'uuid' => $uuid,
            'field_name' => 'form_input_1',
            'plain_text' => $faker->sentence(),
            'screen_id' => $attackerScreen->id,
            'task_id' => $attackerTask->id,
            'request_id' => $attackerTask->process_request_id,
        ]);

        $response->assertStatus(422);

        $decrypt = $this->decryptAs($victim, $victimScreen, $uuid, $victimTask);
        $decrypt->assertStatus(200);
        $this->assertEquals('victim-secret', $decrypt->content());
    }

    public function test_decrypt_rejects_copied_uuid_on_unrelated_request()
    {
        $victim = User::factory()->create();
        $attacker = User::factory()->create();
        $victimScreen = $this->encryptedScreenFor($victim);
        $attackerScreen = $this->encryptedScreenFor($attacker);

        $victimTask = $this->taskFor($victim, []);
        $uuid = $this->encryptAs($victim, $victimScreen, 'victim-secret', $victimTask);
        $victimTask->processRequest->data = ['form_input_1' => $uuid];
        $victimTask->processRequest->save();

        $attackerTask = $this->taskFor($attacker, ['form_input_1' => $uuid]);

        $response = $this->decryptAs($attacker, $attackerScreen, $uuid, $attackerTask);

        $response->assertStatus(422);
    }

    public function test_decrypt_allows_subprocess_request()
    {
        $user = User::factory()->create();
        $screen = $this->encryptedScreenFor($user);
        $parentTask = $this->taskFor($user, []);
        $uuid = $this->encryptAs($user, $screen, 'shared-secret', $parentTask);
        $parentTask->processRequest->data = ['form_input_1' => $uuid];
        $parentTask->processRequest->save();

        $childProcess = Process::factory()->create();
        $childRequest = ProcessRequest::factory()->create([
            'process_id' => $childProcess->id,
            'user_id' => $user->id,
            'parent_request_id' => $parentTask->process_request_id,
            'data' => [
                'form_input_1' => $uuid,
                '_parent' => ['request_id' => $parentTask->process_request_id],
            ],
        ]);
        $childTask = $this->taskFor($user, $childRequest->data, $childRequest);

        $response = $this->decryptAs($user, $screen, $uuid, $childTask);

        $response->assertStatus(200);
        $this->assertEquals('shared-secret', $response->content());
    }

    public function test_decrypt_rejects_unassigned_user()
    {
        $assigned = User::factory()->create();
        $unassigned = User::factory()->create();
        $screen = $this->encryptedScreenFor($assigned);
        $task = $this->taskFor($assigned, []);
        $uuid = $this->encryptAs($assigned, $screen, 'secret-value', $task);
        $task->processRequest->data = ['form_input_1' => $uuid];
        $task->processRequest->save();

        $response = $this->decryptAs($unassigned, $screen, $uuid, $task);

        $response->assertStatus(422);
    }

    public function test_decrypt_rejects_user_who_cannot_view_task()
    {
        $assignee = User::factory()->create();
        $other = User::factory()->create();
        $screen = $this->encryptedScreenFor($other);
        $task = $this->taskFor($assignee, []);
        $uuid = $this->encryptAs($assignee, $this->encryptedScreenFor($assignee), 'secret-value', $task);
        $task->processRequest->data = ['form_input_1' => $uuid];
        $task->processRequest->save();

        $response = $this->decryptAs($other, $screen, $uuid, $task);

        $response->assertStatus(422);
    }

    public function test_decrypt_uses_task_draft_value()
    {
        $user = User::factory()->create();
        $screen = $this->encryptedScreenFor($user);
        $task = $this->taskFor($user, []);
        $uuid = $this->encryptAs($user, $screen, 'draft-secret', $task);

        TaskDraft::factory()->create([
            'task_id' => $task->id,
            'data' => ['form_input_1' => $uuid],
        ]);

        $response = $this->decryptAs($user, $screen, $uuid, $task);

        $response->assertStatus(200);
        $this->assertEquals('draft-secret', $response->content());
    }

    public function test_decrypt_finds_uuid_in_record_list()
    {
        $user = User::factory()->create();
        $screen = $this->encryptedScreenFor($user);
        $task = $this->taskFor($user, []);
        $uuid = $this->encryptAs($user, $screen, 'row-secret', $task);
        $task->processRequest->data = [
            'records' => [
                ['form_input_1' => $uuid],
            ],
        ];
        $task->processRequest->save();

        $response = $this->decryptAs($user, $screen, $uuid, $task);

        $response->assertStatus(200);
        $this->assertEquals('row-secret', $response->content());
    }

    public function test_creator_can_reveal_before_task_is_saved()
    {
        $user = User::factory()->create();
        $screen = $this->encryptedScreenFor($user);
        $task = $this->taskFor($user, []);
        $uuid = $this->encryptAs($user, $screen, 'unsaved-secret', $task);

        $response = $this->decryptAs($user, $screen, $uuid, $task);

        $response->assertStatus(200);
        $this->assertEquals('unsaved-secret', $response->content());
    }

    public function test_creator_fallback_without_request_context()
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $screen = $this->encryptedScreenFor($user);
        $otherScreen = $this->encryptedScreenFor($other);

        $encrypt = $this->actingAs($user, 'api')->json('POST', '/api/1.0/encrypted_data/encryptText', [
            'field_name' => 'form_input_1',
            'plain_text' => 'webentry-secret',
            'screen_id' => $screen->id,
        ]);
        $encrypt->assertStatus(200);
        $uuid = $encrypt->content();

        $reveal = $this->actingAs($user, 'api')->json('POST', '/api/1.0/encrypted_data/decryptText', [
            'uuid' => $uuid,
            'field_name' => 'form_input_1',
            'screen_id' => $screen->id,
        ]);
        $reveal->assertStatus(200);
        $this->assertEquals('webentry-secret', $reveal->content());

        $stolen = $this->actingAs($other, 'api')->json('POST', '/api/1.0/encrypted_data/decryptText', [
            'uuid' => $uuid,
            'field_name' => 'form_input_1',
            'screen_id' => $otherScreen->id,
        ]);
        $stolen->assertStatus(422);
    }

    public function test_decrypt_with_request_id_context()
    {
        $user = User::factory()->create();
        $screen = $this->encryptedScreenFor($user);
        $task = $this->taskFor($user, []);
        $uuid = $this->encryptAs($user, $screen, 'summary-secret', $task);
        $task->processRequest->data = ['form_input_1' => $uuid];
        $task->processRequest->save();

        $response = $this->actingAs($user, 'api')->json('POST', '/api/1.0/encrypted_data/decryptText', [
            'uuid' => $uuid,
            'field_name' => 'form_input_1',
            'screen_id' => $screen->id,
            'request_id' => $task->process_request_id,
        ]);

        $response->assertStatus(200);
        $this->assertEquals('summary-secret', $response->content());
    }

    private function encryptedScreenFor(User $user): Screen
    {
        $content = file_get_contents(__DIR__ . '/screens/test_encrypted_field.json');
        $content = str_replace('"9999999999"', $user->id, $content);
        $content = str_replace('"8888888888"', '', $content);

        return Screen::factory()->create(['config' => json_decode($content, true)]);
    }

    private function taskFor(User $user, array $data, ?ProcessRequest $request = null): ProcessRequestToken
    {
        if (!$request) {
            $process = Process::factory()->create();
            $request = ProcessRequest::factory()->create([
                'process_id' => $process->id,
                'user_id' => $user->id,
                'data' => $data,
            ]);
        }

        return ProcessRequestToken::factory()->create([
            'process_id' => $request->process_id,
            'process_request_id' => $request->id,
            'user_id' => $user->id,
            'status' => 'ACTIVE',
            'completed_at' => null,
        ]);
    }

    private function encryptAs(User $user, Screen $screen, string $plainText, ProcessRequestToken $task): string
    {
        $response = $this->actingAs($user, 'api')->json('POST', '/api/1.0/encrypted_data/encryptText', [
            'field_name' => 'form_input_1',
            'plain_text' => $plainText,
            'screen_id' => $screen->id,
            'task_id' => $task->id,
            'request_id' => $task->process_request_id,
        ]);
        $response->assertStatus(200);

        return $response->content();
    }

    private function decryptAs(User $user, Screen $screen, string $uuid, ProcessRequestToken $task)
    {
        return $this->actingAs($user, 'api')->json('POST', '/api/1.0/encrypted_data/decryptText', [
            'uuid' => $uuid,
            'field_name' => 'form_input_1',
            'screen_id' => $screen->id,
            'task_id' => $task->id,
            'request_id' => $task->process_request_id,
        ]);
    }
}
