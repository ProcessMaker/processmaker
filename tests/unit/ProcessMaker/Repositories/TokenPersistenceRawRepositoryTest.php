<?php

declare(strict_types=1);

namespace Tests\Unit\ProcessMaker\Repositories;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use ProcessMaker\Models\Process;
use ProcessMaker\Models\ProcessRequest;
use ProcessMaker\Models\ProcessRequestToken;
use ProcessMaker\Repositories\TokenPersistenceRawRepository;
use Tests\TestCase;

class TokenPersistenceRawRepositoryTest extends TestCase
{
    protected function tearDown(): void
    {
        Config::set('app.token_persistence_raw_enabled', false);
        parent::tearDown();
    }

    public function testSaveActivatedTokenUpdatesRowWithRawSql(): void
    {
        $request = ProcessRequest::factory()->create();
        $token = ProcessRequestToken::factory()->create([
            'process_request_id' => $request->id,
            'process_id' => $request->process_id,
            'status' => 'CLOSED',
            'element_name' => 'Old',
        ]);

        $token->status = 'ACTIVE';
        $token->element_name = 'Updated Task';
        $token->user_id = $request->user_id;

        app(TokenPersistenceRawRepository::class)->saveActivatedToken($token);

        $this->assertDatabaseHas('process_request_tokens', [
            'id' => $token->id,
            'status' => 'ACTIVE',
            'element_name' => 'Updated Task',
        ]);
    }

    public function testPersistInstanceUpdatedMergesDataWithoutEloquentSave(): void
    {
        $request = ProcessRequest::factory()->create([
            'data' => ['existing' => 'value'],
            'execution_revision' => 2,
        ]);
        $request->loadProcessRequestInstance();

        $request->getDataStore()->putData('new_key', 'new_value');
        $request->last_stage_name = 'Review';

        app(TokenPersistenceRawRepository::class)->persistInstanceUpdated($request);

        $request->refresh();

        $this->assertSame('value', $request->data['existing']);
        $this->assertSame('new_value', $request->data['new_key']);
        $this->assertSame(3, (int) $request->execution_revision);
        $this->assertSame('Review', $request->last_stage_name);
    }

    public function testSaveClosedTokenPersistsDataAsJsonObjectNotDoubleEncodedString(): void
    {
        $request = ProcessRequest::factory()->create();
        $token = ProcessRequestToken::factory()->create([
            'process_request_id' => $request->id,
            'process_id' => $request->process_id,
            'status' => 'ACTIVE',
            'data' => [],
        ]);

        $token->status = 'CLOSED';
        $token->data = ['form_input_1' => 'expected value'];
        $token->token_properties = ['data' => ['loop' => true]];

        app(TokenPersistenceRawRepository::class)->saveClosedToken($token);
        $token->refresh();

        $this->assertIsArray($token->data);
        $this->assertSame('expected value', $token->data['form_input_1']);
        $this->assertIsArray($token->token_properties);

        $row = DB::selectOne(
            'SELECT JSON_TYPE(data) AS data_type, JSON_TYPE(token_properties) AS props_type FROM process_request_tokens WHERE id = ?',
            [$token->id]
        );
        $this->assertSame('OBJECT', $row->data_type);
        $this->assertSame('OBJECT', $row->props_type);
    }

    public function testSaveCompletedTokenPersistsTokenPropertiesAsJsonObject(): void
    {
        $request = ProcessRequest::factory()->create();
        $token = ProcessRequestToken::factory()->create([
            'process_request_id' => $request->id,
            'process_id' => $request->process_id,
            'status' => 'ACTIVE',
        ]);

        $token->status = 'COMPLETED';
        $token->completed_at = now();
        $token->token_properties = ['mi_index' => 2];

        app(TokenPersistenceRawRepository::class)->saveCompletedToken($token);
        $token->refresh();

        $this->assertIsArray($token->token_properties);
        $this->assertSame(2, $token->token_properties['mi_index']);

        $row = DB::selectOne(
            'SELECT JSON_TYPE(token_properties) AS props_type FROM process_request_tokens WHERE id = ?',
            [$token->id]
        );
        $this->assertSame('OBJECT', $row->props_type);
    }

    public function testSaveCompletedTokenDispatchesEloquentSavingUpdatedAndSavedEvents(): void
    {
        $request = ProcessRequest::factory()->create();
        $token = ProcessRequestToken::factory()->create([
            'process_request_id' => $request->id,
            'process_id' => $request->process_id,
            'status' => 'ACTIVE',
        ]);

        $token->status = 'COMPLETED';
        $token->completed_at = now();

        $savingIds = [];
        $updatedIds = [];
        $savedIds = [];
        ProcessRequestToken::saving(static function (ProcessRequestToken $model) use (&$savingIds): void {
            $savingIds[] = (int) $model->id;
        });
        ProcessRequestToken::updated(static function (ProcessRequestToken $model) use (&$updatedIds): void {
            $updatedIds[] = (int) $model->id;
        });
        ProcessRequestToken::saved(static function (ProcessRequestToken $model) use (&$savedIds): void {
            $savedIds[] = (int) $model->id;
        });

        app(TokenPersistenceRawRepository::class)->saveCompletedToken($token);

        $tokenId = (int) $token->id;
        $this->assertSame([$tokenId], $savingIds);
        $this->assertSame([$tokenId], $updatedIds);
        $this->assertSame([$tokenId], $savedIds);
    }

    public function testCleanTokenPersistFiresOnlySavedAndKeepsUpdatedAt(): void
    {
        $request = ProcessRequest::factory()->create();
        $token = ProcessRequestToken::factory()->create([
            'process_request_id' => $request->id,
            'process_id' => $request->process_id,
            'status' => 'ACTIVE',
            'updated_at' => now()->subDay(),
        ]);
        $token->refresh();
        $originalUpdatedAt = $token->updated_at;

        $updatedCount = 0;
        $savedCount = 0;
        ProcessRequestToken::updated(static function () use (&$updatedCount): void {
            $updatedCount++;
        });
        ProcessRequestToken::saved(static function () use (&$savedCount): void {
            $savedCount++;
        });

        app(TokenPersistenceRawRepository::class)->saveCompletedToken($token);

        $this->assertSame(0, $updatedCount);
        $this->assertSame(1, $savedCount);
        $this->assertFalse($token->isDirty('updated_at'));

        $token->refresh();
        $this->assertTrue($token->updated_at->equalTo($originalUpdatedAt));
    }

    public function testCompleteThenCloseSameTokenKeepsCompletedAtMs(): void
    {
        $request = ProcessRequest::factory()->create();
        $token = ProcessRequestToken::factory()->create([
            'process_request_id' => $request->id,
            'process_id' => $request->process_id,
            'status' => 'ACTIVE',
            'completed_at' => null,
            'completed_at_ms' => null,
        ]);
        $repository = app(TokenPersistenceRawRepository::class);

        $this->travelTo(now()->startOfSecond());
        $token->status = 'COMPLETED';
        $token->completed_at = now();
        $repository->saveCompletedToken($token);
        $completedAtMs = DB::selectOne('SELECT completed_at_ms FROM process_request_tokens WHERE id = ?', [$token->id])->completed_at_ms;
        $this->assertNotNull($completedAtMs);
        $this->assertFalse($token->isDirty('completed_at'));

        $this->travel(5)->seconds();
        $token->status = 'CLOSED';
        $repository->saveClosedToken($token);

        $row = DB::selectOne('SELECT status, completed_at_ms FROM process_request_tokens WHERE id = ?', [$token->id]);
        $this->assertSame('CLOSED', $row->status);
        $this->assertSame($completedAtMs, $row->completed_at_ms);
    }

    public function testRawTokenPersistKeepsUnwrittenColumnsDirty(): void
    {
        $request = ProcessRequest::factory()->create();
        $token = ProcessRequestToken::factory()->create([
            'process_request_id' => $request->id,
            'process_id' => $request->process_id,
            'status' => 'ACTIVE',
            'element_name' => 'Original',
        ]);

        $token->status = 'COMPLETED';
        $token->completed_at = now();
        // element_name is not part of the completed raw payload.
        $token->element_name = 'Pending Eloquent Save';

        app(TokenPersistenceRawRepository::class)->saveCompletedToken($token);

        $this->assertFalse($token->isDirty('status'));
        $this->assertTrue($token->isDirty('element_name'));

        $token->save();
        $this->assertDatabaseHas('process_request_tokens', [
            'id' => $token->id,
            'status' => 'COMPLETED',
            'element_name' => 'Pending Eloquent Save',
        ]);
    }

    public function testSaveCompletedTokenPersistsCompletedAtMsFromSavingObserver(): void
    {
        $request = ProcessRequest::factory()->create();
        $token = ProcessRequestToken::factory()->create([
            'process_request_id' => $request->id,
            'process_id' => $request->process_id,
            'status' => 'ACTIVE',
            'completed_at' => null,
            'completed_at_ms' => null,
        ]);

        $token->status = 'COMPLETED';
        $token->completed_at = now();

        app(TokenPersistenceRawRepository::class)->saveCompletedToken($token);

        $token->refresh();
        $this->assertNotNull($token->completed_at_ms);
    }

    public function testUpdateTokenAbortsWhenSavingListenerReturnsFalse(): void
    {
        $request = ProcessRequest::factory()->create();
        $token = ProcessRequestToken::factory()->create([
            'process_request_id' => $request->id,
            'process_id' => $request->process_id,
            'status' => 'ACTIVE',
            'element_name' => 'Original',
        ]);

        $token->status = 'CLOSED';
        $token->element_name = 'Should Not Persist';

        ProcessRequestToken::saving(static function (): bool {
            return false;
        });

        app(TokenPersistenceRawRepository::class)->saveClosedToken($token);

        $token->refresh();
        $this->assertSame('ACTIVE', $token->status);
        $this->assertSame('Original', $token->element_name);
    }

    public function testSaveActivatedTokenPersistsSelfServiceGroupsAndTokenPropertiesAsJsonObjects(): void
    {
        $request = ProcessRequest::factory()->create();
        $token = ProcessRequestToken::factory()->create([
            'process_request_id' => $request->id,
            'process_id' => $request->process_id,
            'status' => 'CLOSED',
            'is_self_service' => true,
        ]);

        $token->status = 'ACTIVE';
        $token->self_service_groups = ['groups' => [10, 20], 'users' => [30]];
        $token->token_properties = ['allow_reassignment' => true];

        app(TokenPersistenceRawRepository::class)->saveActivatedToken($token);
        $token->refresh();

        $this->assertIsArray($token->self_service_groups);
        $this->assertSame([10, 20], $token->self_service_groups['groups']);
        $this->assertIsArray($token->token_properties);
        $this->assertTrue($token->token_properties['allow_reassignment']);

        $row = DB::selectOne(
            'SELECT JSON_TYPE(self_service_groups) AS groups_type, JSON_TYPE(token_properties) AS props_type FROM process_request_tokens WHERE id = ?',
            [$token->id]
        );
        $this->assertSame('OBJECT', $row->groups_type);
        $this->assertSame('OBJECT', $row->props_type);
    }

    public function testPersistInstanceUpdatedPersistsRequestDataAsJsonObject(): void
    {
        $request = ProcessRequest::factory()->create([
            'data' => ['existing' => 'value'],
            'execution_revision' => 0,
        ]);
        $request->loadProcessRequestInstance();
        $request->getDataStore()->putData('added', 'from_store');

        app(TokenPersistenceRawRepository::class)->persistInstanceUpdated($request);

        $row = DB::selectOne(
            'SELECT JSON_TYPE(data) AS data_type FROM process_requests WHERE id = ?',
            [$request->id]
        );
        $this->assertSame('OBJECT', $row->data_type);

        $request->refresh();
        $this->assertIsArray($request->data);
        $this->assertSame('value', $request->data['existing']);
        $this->assertSame('from_store', $request->data['added']);
    }

    public function testPersistInstanceUpdatedResolvesCaseTitleVariables(): void
    {
        $process = Process::factory()->create([
            'case_title' => 'Case for {{customer_name}}',
        ]);
        $request = ProcessRequest::factory()->create([
            'process_id' => $process->id,
            'data' => [],
            'case_title' => 'Case for ',
            'case_title_formatted' => 'Case for ',
            'execution_revision' => 0,
        ]);
        $request->setRelation('process', $process);
        $request->loadProcessRequestInstance();
        $request->getDataStore()->putData('customer_name', 'Acme Corp');

        app(TokenPersistenceRawRepository::class)->persistInstanceUpdated($request);

        $request->refresh();

        $this->assertSame('Case for Acme Corp', $request->case_title);
        $this->assertSame('Case for <b>Acme Corp</b>', $request->case_title_formatted);
    }

    public function testPersistInstanceUpdatedPropagatesCaseTitleToChildrenAfterParentPersist(): void
    {
        $process = Process::factory()->create([
            'case_title' => 'Case for {{customer_name}}',
        ]);
        $parent = ProcessRequest::factory()->create([
            'process_id' => $process->id,
            'data' => [],
            'case_title' => 'Case for ',
            'case_title_formatted' => 'Case for ',
            'execution_revision' => 0,
        ]);
        $child = ProcessRequest::factory()->create([
            'process_id' => $process->id,
            'parent_request_id' => $parent->id,
            'case_title' => 'stale child title',
            'case_title_formatted' => 'stale child title',
        ]);

        $parent->setRelation('process', $process);
        $parent->loadProcessRequestInstance();
        $parent->getDataStore()->putData('customer_name', 'Acme Corp');

        app(TokenPersistenceRawRepository::class)->persistInstanceUpdated($parent);

        $parent->refresh();
        $child->refresh();

        $this->assertSame('Case for Acme Corp', $parent->case_title);
        $this->assertSame('Case for Acme Corp', $child->case_title);
        $this->assertSame('Case for <b>Acme Corp</b>', $child->case_title_formatted);
    }

    public function testPersistInstanceUpdatedDispatchesEloquentSavingUpdatedAndSavedEvents(): void
    {
        $request = ProcessRequest::factory()->create([
            'data' => ['existing' => 'value'],
            'execution_revision' => 0,
        ]);
        $request->loadProcessRequestInstance();
        $request->getDataStore()->putData('new_key', 'new_value');

        $savingIds = [];
        $updatedIds = [];
        $savedIds = [];
        ProcessRequest::saving(static function (ProcessRequest $model) use (&$savingIds): void {
            $savingIds[] = (int) $model->id;
        });
        ProcessRequest::updated(static function (ProcessRequest $model) use (&$updatedIds): void {
            $updatedIds[] = (int) $model->id;
        });
        ProcessRequest::saved(static function (ProcessRequest $model) use (&$savedIds): void {
            $savedIds[] = (int) $model->id;
        });

        app(TokenPersistenceRawRepository::class)->persistInstanceUpdated($request);

        $requestId = (int) $request->id;
        $this->assertSame([$requestId], $savingIds);
        $this->assertSame([$requestId], $updatedIds);
        $this->assertSame([$requestId], $savedIds);
    }

    public function testPersistInstanceUpdatedMarksWrittenColumnsAsPersisted(): void
    {
        $request = ProcessRequest::factory()->create([
            'data' => ['existing' => 'value'],
            'execution_revision' => 0,
        ]);
        $request->loadProcessRequestInstance();
        $request->getDataStore()->putData('new_key', 'new_value');

        $repository = app(TokenPersistenceRawRepository::class);
        $repository->persistInstanceUpdated($request);

        $this->assertFalse($request->isDirty('data'));
        $this->assertFalse($request->isDirty('execution_revision'));

        $repository->persistInstanceUpdated($request);

        $request->refresh();
        $this->assertSame(2, (int) $request->execution_revision);
        $this->assertSame('new_value', $request->data['new_key']);
    }

    public function testPersistInstanceUpdatedAbortsWhenSavingListenerReturnsFalse(): void
    {
        $request = ProcessRequest::factory()->create([
            'data' => ['existing' => 'value'],
            'execution_revision' => 4,
        ]);
        $request->loadProcessRequestInstance();
        $request->getDataStore()->putData('new_key', 'new_value');

        ProcessRequest::saving(static function (): bool {
            return false;
        });

        app(TokenPersistenceRawRepository::class)->persistInstanceUpdated($request);

        $request->refresh();
        $this->assertSame(4, (int) $request->execution_revision);
        $this->assertArrayNotHasKey('new_key', $request->data);
    }

    public function testPersistInstanceUpdatedPersistsDataMutatedDuringSaving(): void
    {
        $request = ProcessRequest::factory()->create([
            'data' => ['existing' => 'value'],
            'execution_revision' => 0,
        ]);
        $request->loadProcessRequestInstance();
        $request->getDataStore()->putData('new_key', 'new_value');

        ProcessRequest::saving(static function (ProcessRequest $model): void {
            $data = is_array($model->data) ? $model->data : [];
            $data['from_saving'] = 'yes';
            $data['meta'] = new \stdClass();
            $model->data = $data;
        });

        $updatedAtSeen = null;
        ProcessRequest::saved(static function (ProcessRequest $model) use (&$updatedAtSeen): void {
            $updatedAtSeen = $model->updated_at;
        });

        $before = $request->updated_at;

        app(TokenPersistenceRawRepository::class)->persistInstanceUpdated($request);

        $request->refresh();
        $this->assertSame('yes', $request->data['from_saving'] ?? null);
        $this->assertSame('new_value', $request->data['new_key'] ?? null);
        $this->assertNotNull($updatedAtSeen);
        $this->assertTrue($updatedAtSeen->greaterThanOrEqualTo($before));
        $this->assertTrue($request->updated_at->greaterThanOrEqualTo($before));

        $row = DB::selectOne(
            'SELECT JSON_TYPE(JSON_EXTRACT(data, \'$.meta\')) AS meta_type FROM process_requests WHERE id = ?',
            [$request->id]
        );
        $this->assertSame('OBJECT', $row->meta_type);
    }

    public function testRefreshCaseTitleFromDataIgnoresMissingParent(): void
    {
        $request = ProcessRequest::factory()->create([
            'parent_request_id' => 999999999,
            'case_title' => 'unchanged',
            'case_title_formatted' => 'unchanged',
            'data' => ['customer_name' => 'Acme'],
        ]);

        $request->refreshCaseTitleFromData();

        $this->assertSame('unchanged', $request->case_title);
        $this->assertSame('unchanged', $request->case_title_formatted);
    }
}
