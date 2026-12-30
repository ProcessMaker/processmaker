<?php

namespace ProcessMaker\Models;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ProcessMaker\Managers\DataManager;
use ProcessMaker\Models\Process;
use ProcessMaker\Models\ProcessMakerModel;
use ProcessMaker\Models\Screen;
use ProcessMaker\Traits\HasUuids;
use Throwable;

class EncryptedData extends ProcessMakerModel
{
    use HasUuids;

    protected $connection = 'processmaker';

    protected $table = 'encrypted_data';

    /**
     * The attributes that aren't mass assignable.
     *
     * @var array
     */
    protected $guarded = [
        'id',
        'uuid',
        'created_at',
        'updated_at',
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'field_name',
        'iv',
        'data',
        'created_by',
        'request_id',
    ];

    /**
     * Check user permission for the encrypted data
     *
     * @param string $userId
     * @param string $screenId
     * @param string $fieldName
     *
     * @throws ValidationException
     */
    public static function checkUserPermission($userId, $screenId, $fieldName)
    {
        // Get screen fields
        $screen = Screen::find($screenId);
        $fields = $screen->getFieldsAttribute()->toArray();

        // Search encrypted fields
        $encryptedFields = array_filter($fields, function ($field) use ($fieldName) {
            return $field->field === $fieldName;
        });

        // Use the first definition
        $encryptedField = array_pop($encryptedFields) ?? null;

        // Run validations
        if (is_null($encryptedField)) {
            throw ValidationException::withMessages([
                'encrypted_field_not_exists' => __("There is no field with the name ':fieldName'.", ['fieldName' => $fieldName]),
            ]);
        }
        if (is_null($encryptedField->encryptedConfig)) {
            throw ValidationException::withMessages([
                'encrypted_field_config_empty' => __('Configuration related to encryption is not found for this field.'),
            ]);
        }
        if (is_null($encryptedField->encryptedConfig['encrypted'])) {
            throw ValidationException::withMessages([
                'encrypted_field_encryption_disabled' => __('Encryption is not enabled for this field.'),
            ]);
        }
        if (empty($encryptedField->encryptedConfig['assignments']['users']) && empty($encryptedField->encryptedConfig['assignments']['groups'])) {
            throw ValidationException::withMessages([
                'encrypted_field_assignments_empty' => __('Configuration related to assignments is missing for this field.'),
            ]);
        }

        // Get groups and users from config
        $groupsAssigned = $encryptedField->encryptedConfig['assignments']['groups'];
        $usersAssigned = $encryptedField->encryptedConfig['assignments']['users'];

        // Get consolidated users list
        $process = new Process();
        $usersAssigned = $process->getConsolidatedUsers($groupsAssigned, $usersAssigned);

        // Validate if current user have permissions for this cencrypted field
        if (!in_array($userId, $usersAssigned)) {
            throw ValidationException::withMessages([
                'encrypted_field_assignments_invalid' => __('You are not assigned to this encrypted field.'),
            ]);
        }
    }

    /**
     * Resolve the task and request used as the viewing context.
     *
     * @throws ValidationException
     */
    public static function resolveViewingContext($taskId, $requestId): array
    {
        $token = null;
        $processRequest = null;

        if ($taskId) {
            $token = ProcessRequestToken::find($taskId);
            if (!$token) {
                throw ValidationException::withMessages([
                    'task_id' => __('The selected Task id is invalid.'),
                ]);
            }
            $processRequest = $token->processRequest;
            if ($requestId && (int) $requestId !== (int) $token->process_request_id) {
                throw ValidationException::withMessages([
                    'request_id' => __('The request id does not match the task.'),
                ]);
            }
        } elseif ($requestId) {
            $processRequest = ProcessRequest::find($requestId);
            if (!$processRequest) {
                throw ValidationException::withMessages([
                    'request_id' => __('The selected Request id is invalid.'),
                ]);
            }
        }

        return [$token, $processRequest];
    }

    /**
     * Require the supplied screen to belong to the current task or request.
     * Legacy rows created before this change skip the check so Reveal still works.
     *
     * @throws ValidationException
     */
    public static function assertScreenMatchesContext($screenId, ?ProcessRequestToken $token, ?ProcessRequest $processRequest, ?self $encryptedData = null): void
    {
        if ($encryptedData && self::isLegacyRow($encryptedData)) {
            return;
        }
        if (!$token && !$processRequest) {
            return;
        }

        $allowed = [];
        if ($token) {
            $allowed = self::screenIdsForToken($token);
        } elseif ($processRequest) {
            $allowed = self::screenIdsForRequest($processRequest);
        }

        if (!in_array((int) $screenId, $allowed, true)) {
            self::denyAccess();
        }
    }

    /**
     * Ensure the current user may read or overwrite this encrypted value.
     *
     * Field assignment is checked separately. This binds the UUID to the
     * current viewing context so a caller cannot decrypt or overwrite a
     * value that is not the current field value they are allowed to see.
     *
     * @throws ValidationException
     */
    public static function assertCanAccessValue(
        User $user,
        self $encryptedData,
        string $fieldName,
        $taskId = null,
        $requestId = null
    ): void {
        [$token, $processRequest] = self::resolveViewingContext($taskId, $requestId);
        self::assertCanViewContext($user, $token, $processRequest);

        $legacy = self::isLegacyRow($encryptedData);

        if ($processRequest) {
            if ($encryptedData->request_id && !self::requestsAreRelated($processRequest, (int) $encryptedData->request_id, $legacy)) {
                self::denyAccess();
            }

            $data = self::viewingData($token, $processRequest);
            if (self::dataContainsFieldUuid($data, $fieldName, $encryptedData->uuid)) {
                if (!$legacy && !$encryptedData->request_id && !self::canClaimUnboundValue($encryptedData, $processRequest, $user)) {
                    self::denyAccess();
                }
                self::bindRequestId($encryptedData, $processRequest);

                return;
            }

            // Conceal then Reveal before the task is saved: the UUID is only
            // on the form. Legacy rows have no created_by, so allow that
            // unsaved Reveal for a user who can already view the task.
            if (self::isCreator($encryptedData, $user) || $legacy) {
                return;
            }

            self::denyAccess();
        }

        // Once a new value is bound to a request, Reveal requires that context.
        if ($encryptedData->request_id) {
            self::denyAccess();
        }

        if (self::isCreator($encryptedData, $user)) {
            return;
        }

        self::denyAccess();
    }

    /**
     * @throws ValidationException
     */
    public static function assertCanViewContext(User $user, ?ProcessRequestToken $token, ?ProcessRequest $processRequest): void
    {
        if ($token && !$user->can('view', $token)) {
            self::denyAccess();
        }
        if (!$token && $processRequest && !$user->can('view', $processRequest)) {
            self::denyAccess();
        }
    }

    /**
     * Bind start-web-entry secrets once the request is saved with those UUIDs.
     */
    public static function bindUnboundValuesFromRequest(ProcessRequest $processRequest): void
    {
        if (!$processRequest->user_id) {
            return;
        }

        $uuids = self::uuidsInData($processRequest->data ?: []);
        if ($uuids === []) {
            return;
        }

        self::whereNull('request_id')
            ->where('created_by', $processRequest->user_id)
            ->whereIn('uuid', $uuids)
            ->update(['request_id' => $processRequest->id]);
    }

    /**
     * Persist the originating request when it becomes known.
     */
    public static function bindRequestId(self $encryptedData, ?ProcessRequest $processRequest): void
    {
        if (!$processRequest || $encryptedData->request_id) {
            return;
        }

        $encryptedData->request_id = $processRequest->id;
        if ($encryptedData->exists) {
            $encryptedData->save();
        }
    }

    /**
     * Merge request or token data with an unsaved task draft.
     */
    public static function viewingData(?ProcessRequestToken $token, ?ProcessRequest $processRequest): array
    {
        $data = [];

        if ($processRequest) {
            $data = $processRequest->data ?: [];
        }

        if ($token) {
            try {
                $tokenData = (new DataManager())->getData($token);
                if (is_array($tokenData) && $tokenData !== []) {
                    $data = array_replace($data, $tokenData);
                }
            } catch (Throwable $e) {
                // Factory-created tokens in tests may not have a workflow instance.
            }
            $draft = $token->draft;
            if ($draft && is_array($draft->data)) {
                $data = array_replace($data, $draft->data);
            }
        }

        return is_array($data) ? $data : [];
    }

    /**
     * True when the field in the viewing data currently holds this UUID.
     * Nested collections and record lists are searched by field name.
     */
    public static function dataContainsFieldUuid($data, string $fieldName, string $uuid): bool
    {
        $found = false;

        if (is_array($data) && $uuid !== '') {
            $found = (array_key_exists($fieldName, $data) && (string) $data[$fieldName] === $uuid)
                || (str_contains($fieldName, '.') && (string) Arr::get($data, $fieldName) === $uuid);

            if (!$found) {
                foreach ($data as $value) {
                    if (is_array($value) && self::dataContainsFieldUuid($value, $fieldName, $uuid)) {
                        $found = true;
                        break;
                    }
                }
            }
        }

        return $found;
    }

    /**
     * Same request, or a parent/child subprocess in either direction.
     */
    public static function requestsAreRelated(ProcessRequest $current, int $storedRequestId, bool $allowDataParent = false): bool
    {
        if ((int) $current->id === $storedRequestId) {
            return true;
        }

        $stored = ProcessRequest::find($storedRequestId);
        if (!$stored) {
            return false;
        }

        return in_array($storedRequestId, self::ancestorRequestIds($current, $allowDataParent), true)
            || in_array((int) $current->id, self::ancestorRequestIds($stored, $allowDataParent), true);
    }

    /**
     * @return int[]
     */
    private static function ancestorRequestIds(ProcessRequest $request, bool $allowDataParent = false): array
    {
        $ids = [];
        $visited = [];
        $current = $request;

        while ($current && !isset($visited[$current->id])) {
            $visited[$current->id] = true;
            $ids[] = (int) $current->id;
            $parentId = $current->parent_request_id;
            if (!$parentId && $allowDataParent) {
                $parentId = Arr::get($current->data, '_parent.request_id');
            }
            $current = $parentId ? ProcessRequest::find($parentId) : null;
        }

        return $ids;
    }

    /**
     * @return int[]
     */
    private static function screenIdsForToken(ProcessRequestToken $token): array
    {
        try {
            $ids = $token->getScreenAndNestedIds() ?: [];
        } catch (Throwable $e) {
            $ids = [];
        }

        $screen = $token->getScreen();
        if ($screen) {
            $ids[] = $screen->id;
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /**
     * @return int[]
     */
    private static function screenIdsForRequest(ProcessRequest $processRequest): array
    {
        $ids = [];
        foreach ($processRequest->tokens as $token) {
            $ids = array_merge($ids, self::screenIdsForToken($token));
        }

        $summary = $processRequest->getSummaryScreen();
        if ($summary) {
            $ids[] = $summary->screen_id ?? $summary->id;
        }
        if ($processRequest->process?->cancel_screen_id) {
            $ids[] = $processRequest->process->cancel_screen_id;
        }
        if ($processRequest->process?->request_detail_screen_id) {
            $ids[] = $processRequest->process->request_detail_screen_id;
        }

        return array_values(array_unique(array_map('intval', array_filter($ids))));
    }

    /**
     * @return string[]
     */
    private static function uuidsInData($data): array
    {
        if (is_string($data) && Str::isUuid($data)) {
            return [$data];
        }
        if (!is_array($data)) {
            return [];
        }

        $uuids = [];
        foreach ($data as $value) {
            $uuids = array_merge($uuids, self::uuidsInData($value));
        }

        return array_values(array_unique($uuids));
    }

    private static function canClaimUnboundValue(self $encryptedData, ProcessRequest $processRequest, User $user): bool
    {
        return self::isCreator($encryptedData, $user)
            || ((int) $encryptedData->created_by === (int) $processRequest->user_id);
    }

    private static function isLegacyRow(self $encryptedData): bool
    {
        return empty($encryptedData->created_by);
    }

    private static function isCreator(self $encryptedData, User $user): bool
    {
        return $encryptedData->created_by && (int) $encryptedData->created_by === (int) $user->id;
    }

    /**
     * @throws ValidationException
     */
    private static function denyAccess(): void
    {
        throw ValidationException::withMessages([
            'encrypted_field_access_denied' => __('You are not authorized to access this encrypted value.'),
        ]);
    }
}
