<?php

declare(strict_types=1);

namespace ProcessMaker\Repositories;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use ProcessMaker\Models\ProcessRequest;
use ProcessMaker\Models\ProcessRequestToken;
use ProcessMaker\Models\ScheduledTask;

class TokenPersistenceRawRepository
{
    /**
     * Persist token fields after persistActivityActivated (token must be fully prepared in memory).
     */
    public function saveActivatedToken(ProcessRequestToken $token): void
    {
        // The Eloquent path uses saveOrFail() here (transaction); completed/closed use save().
        $this->updateToken($token, [
            'status',
            'element_id',
            'element_type',
            'element_name',
            'process_id',
            'process_request_id',
            'user_id',
            'is_self_service',
            'self_service_groups',
            'due_at',
            'initiated_at',
            'riskchanges_at',
            'token_properties',
            'stage_id',
            'stage_name',
        ], true);
    }

    /**
     * Persist token fields after persistActivityCompleted.
     */
    public function saveCompletedToken(ProcessRequestToken $token): void
    {
        $this->updateToken($token, [
            'status',
            'element_id',
            'process_request_id',
            'completed_at',
            'token_properties',
        ]);
    }

    /**
     * Persist token fields after persistActivityClosed.
     */
    public function saveClosedToken(ProcessRequestToken $token): void
    {
        $persisted = $this->updateToken($token, [
            'status',
            'element_id',
            'element_type',
            'element_name',
            'process_id',
            'process_request_id',
            'data',
            'token_properties',
        ]);

        if ($persisted) {
            $this->deleteScheduledTasksForToken($token);
        }
    }

    /**
     * Analog to ExecutionInstanceRepository::persistInstanceUpdated without Eloquent save.
     */
    public function persistInstanceUpdated(ProcessRequest $instance): void
    {
        $store = $instance->getDataStore();
        $row = DB::selectOne(
            'SELECT data, execution_revision FROM process_requests WHERE id = ? LIMIT 1',
            [$instance->getKey()]
        );

        if (!$instance->status) {
            $instance->status = 'ACTIVE';
        }

        $storedData = $row && $row->data ? json_decode((string) $row->data, true) : [];
        $mergedData = $store->updateArray(is_array($storedData) ? $storedData : []);
        $newRevision = (int) ($row->execution_revision ?? 0) + 1;

        $instance->data = $mergedData;
        $instance->execution_revision = $newRevision;

        // Raw UPDATE skips Eloquent save(); fire saving while dirty so observers
        // (case title, packages) run as they would on saveOrFail().
        if ($instance->dispatchSavingForRawPersist() === false) {
            return;
        }

        // Rebuild payload after saving so listener mutations are persisted.
        // Use the casted attribute string (same as saveOrFail) to keep JSON object shapes.
        $dataAttribute = $instance->getAttributes()['data'] ?? null;
        if (!is_string($dataAttribute)) {
            $dataAttribute = json_encode(is_array($instance->data) ? $instance->data : []);
        }

        $updatedAt = Carbon::now();
        $instance->updated_at = $updatedAt;

        $payload = [
            'data' => $dataAttribute,
            'execution_revision' => $instance->execution_revision,
            'case_title' => $instance->case_title,
            'case_title_formatted' => $instance->case_title_formatted,
            'updated_at' => $updatedAt,
        ];

        foreach (['status', 'last_stage_id', 'last_stage_name', 'progress', 'completed_at'] as $field) {
            if (array_key_exists($field, $instance->getDirty())) {
                $payload[$field] = $instance->getAttributes()[$field];
            }
        }

        DB::transaction(function () use ($instance, $payload): void {
            $this->runUpdate('process_requests', (int) $instance->getKey(), $payload);
            $instance->syncChanges();
            // updated/saved: core + package observers (acol_transcripts, cancel, etc.) and Scout.
            $instance->dispatchUpdatedAndSavedForRawPersist();
            $this->syncPersistedOriginal($instance, array_keys($payload));
        });
    }

    /**
     * @param list<string> $fields
     */
    private function updateToken(ProcessRequestToken $token, array $fields, bool $useTransaction = false): bool
    {
        $tokenId = (int) $token->getKey();
        if ($tokenId <= 0) {
            $token->saveOrFail();

            return true;
        }

        // Raw UPDATE skips Eloquent save(); fire saving while dirty so observers
        // (version_id, completed_at_ms, packages) run as they would on saveOrFail().
        if ($token->dispatchSavingForRawPersist() === false) {
            return false;
        }

        $fieldsToPersist = $fields;
        foreach (['version_id', 'version_type', 'completed_at_ms'] as $observerField) {
            if (
                !in_array($observerField, $fieldsToPersist, true)
                && array_key_exists($observerField, $token->getDirty())
            ) {
                $fieldsToPersist[] = $observerField;
            }
        }

        if ($token->isDirty($fieldsToPersist)) {
            $this->writeToken($token, $tokenId, $fieldsToPersist, $useTransaction);
        } else {
            // Clean save: Eloquent skips the UPDATE and fires only "saved".
            $token->dispatchUpdatedAndSavedForRawPersist(false);
        }

        return true;
    }

    /**
     * @param list<string> $fieldsToPersist
     */
    private function writeToken(ProcessRequestToken $token, int $tokenId, array $fieldsToPersist, bool $useTransaction): void
    {
        $updatedAt = Carbon::now();
        $token->updated_at = $updatedAt;

        $payload = [];
        foreach ($fieldsToPersist as $field) {
            if (!array_key_exists($field, $token->getAttributes())) {
                continue;
            }
            $payload[$field] = $this->serializeColumnValue($token->getAttributes()[$field]);
        }
        $payload['updated_at'] = $updatedAt;

        $persist = function () use ($token, $tokenId, $payload): void {
            $this->runUpdate('process_request_tokens', $tokenId, $payload);
            $token->syncChanges();
            // updated/saved: core + package observers and Scout.
            $token->dispatchUpdatedAndSavedForRawPersist();
            $this->syncPersistedOriginal($token, array_keys($payload));
        };

        $useTransaction ? DB::transaction($persist) : $persist();
    }

    /**
     * Mark only the written columns as persisted, like Eloquent's syncOriginal() after saved.
     * Dirty columns outside the raw payload stay dirty so a later save() still writes them.
     *
     * @param list<string> $columns
     */
    private function syncPersistedOriginal(Model $model, array $columns): void
    {
        $attributes = $model->getAttributes();
        $model->syncOriginalAttributes(
            array_values(array_filter($columns, static fn (string $column): bool => array_key_exists($column, $attributes)))
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function runUpdate(string $table, int $id, array $payload): void
    {
        if ($payload === []) {
            return;
        }

        $columns = array_keys($payload);
        $assignments = implode(', ', array_map(static fn (string $column): string => "`{$column}` = ?", $columns));
        $values = array_values($payload);
        $values[] = $id;

        DB::update("UPDATE `{$table}` SET {$assignments} WHERE `id` = ?", $values);
    }

    private function serializeColumnValue(mixed $value): mixed
    {
        if ($value instanceof Carbon) {
            return $value->format('Y-m-d H:i:s');
        }

        return $value;
    }

    private function deleteScheduledTasksForToken(ProcessRequestToken $token): void
    {
        $tokenId = (int) $token->getKey();
        if ($tokenId <= 0) {
            return;
        }

        ScheduledTask::query()
            ->where('process_request_token_id', $tokenId)
            ->delete();
    }
}
