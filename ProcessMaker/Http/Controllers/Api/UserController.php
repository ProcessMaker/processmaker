<?php

namespace ProcessMaker\Http\Controllers\Api;

use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use ProcessMaker\Events\UserCreated;
use ProcessMaker\Events\UserDeleted;
use ProcessMaker\Events\UserGroupMembershipUpdated;
use ProcessMaker\Events\UserRestored;
use ProcessMaker\Events\UserUpdated;
use ProcessMaker\Exception\ReferentialIntegrityException;
use ProcessMaker\Filters\SaveSession;
use ProcessMaker\Http\Controllers\Auth\TwoFactorAuthController;
use ProcessMaker\Http\Controllers\Controller;
use ProcessMaker\Http\Resources\ApiCollection;
use ProcessMaker\Http\Resources\Users as UserResource;
use ProcessMaker\Models\ProcessRequestToken;
use ProcessMaker\Models\User;
use ProcessMaker\Package\Auth\Models\SsoUser;
use ProcessMaker\RecommendationEngine;
use ProcessMaker\TwoFactorAuthentication;

class UserController extends Controller
{
    /**
     * A whitelist of attributes that should not be
     * sanitized by our SanitizeInput middleware.
     *
     * @var array
     */
    public $doNotSanitize = [
        'username', // has alpha_dash rule
        'password',
        'firstname', // validated as plain text by User::rules()
        'lastname', // validated as plain text by User::rules()
        'title', // validated as plain text by User::rules()
    ];

    /**
     * Fields accepted when a non-administrative user updates their own profile.
     *
     * @var array<string>
     */
    private const SELF_SERVICE_UPDATE_FIELDS = [
        'username',
        'password',
        'firstname',
        'lastname',
        'title',
        'email',
        'address',
        'city',
        'state',
        'postal',
        'country',
        'phone',
        'fax',
        'cell',
        'timezone',
        'datetime_format',
        'status',
        'avatar',
        'preferences_2fa',
        'connected_accounts',
        'meta',
        'valpassword',
    ];

    /**
     * Metadata fields accepted during a self-service profile update.
     *
     * @var array<string>
     */
    private const SELF_SERVICE_META_FIELDS = [
        'disableRecommendations',
    ];

    /**
     * Display a listing of the resource.
     *
     * @return Response
     *
     *     @OA\Get(
     *     path="/users",
     *     summary="Returns all users",
     *     operationId="getUsers",
     *     tags={"Users"},
     *     @OA\Parameter(ref="#/components/parameters/status"),
     *     @OA\Parameter(
     *         name="filter",
     *         in="query",
     *         description="Filter results by string. Searches First Name, Last Name, Email and Username.",
     *         @OA\Schema(type="string"),
     *     ),
     *     @OA\Parameter(ref="#/components/parameters/order_by"),
     *     @OA\Parameter(ref="#/components/parameters/order_direction"),
     *     @OA\Parameter(ref="#/components/parameters/per_page"),
     *     @OA\Parameter(ref="#/components/parameters/include"),
     *     @OA\Parameter(
     *         name="exclude_ids",
     *         in="query",
     *         description="Comma separated list of IDs to exclude from the response",
     *         @OA\Schema(type="string", default=""),
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="list of users",
     *         @OA\JsonContent(
     *             type="object",
     *             @OA\Property(
     *                 property="data",
     *                 type="array",
     *                 @OA\Items(ref="#/components/schemas/users"),
     *             ),
     *             @OA\Property(
     *                 property="meta",
     *                 type="object",
     *                 ref="#/components/schemas/metadata",
     *             ),
     *         ),
     *     ),
     * )
     */
    public function index(Request $request)
    {
        if (!(Auth::user()->can('view-users') ||
            Auth::user()->can('create-processes') ||
            Auth::user()->can('edit-processes') ||
            Auth::user()->can('create-projects') ||
            Auth::user()->can('view-projects'))) {
            throw new AuthorizationException(__('Not authorized to view users.'));
        }
        $query = User::nonSystem();

        $filter = $request->input('filter', '');
        if (!empty($filter)) {
            $filter = '%' . $filter . '%';
            $query->where(function ($query) use ($filter) {
                $query->where('username', 'like', $filter)
                    ->orWhere('firstname', 'like', $filter)
                    ->orWhere('lastname', 'like', $filter)
                    ->orWhere('email', 'like', $filter);
            });
        }

        // Adds a parameter to exclude users by id.
        $exclude_ids = $request->input('exclude_ids', '');
        if ($exclude_ids) {
            $exclude_ids = explode(',', $exclude_ids);
            $query->whereNotIn('id', $exclude_ids);
        }

        if ($request->has('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->has('mention_username')) {
            $query->where('username', 'like', $request->input('mention_username') . '%');
        }

        $order_by = 'username';
        $order_direction = 'ASC';

        if ($request->has('order_by')) {
            $order_by = $request->input('order_by');
        }

        if ($request->has('order_direction')) {
            $order_direction = $request->input('order_direction');
        }

        $response =
            $query->orderBy(
                $request->input('order_by', $order_by),
                $request->input('order_direction', $order_direction)
            )
            ->paginate($request->input('per_page', 10));

        return new ApiCollection($response);
    }

    /**
     * Display a listing of users and their task counts.
     *
     * @param Request $request
     * @return Response
     *
     * @OA\Get(
     *     path="/users_task_count",
     *     summary="Returns all users and their total tasks",
     *     operationId="getUsersTaskCount",
     *     tags={"Users"},
     *     @OA\Parameter(
     *         name="filter",
     *         in="query",
     *         description="Filter results by string. Searches First Name, Last Name, Email, or Username.",
     *         @OA\Schema(type="string"),
     *     ),
     *     @OA\Parameter(
     *         name="include_ids",
     *         in="query",
     *         description="Comma separated list of user IDs to include in the response. Eg. 1,2,3",
     *         @OA\Schema(type="string", default=""),
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="List of users with task counts",
     *         @OA\JsonContent(
     *             type="object",
     *             @OA\Property(
     *                 property="data",
     *                 type="array",
     *                 @OA\Items(ref="#/components/schemas/users"),
     *             ),
     *             @OA\Property(
     *                 property="meta",
     *                 type="object",
     *                 ref="#/components/schemas/metadata",
     *             ),
     *         ),
     *     ),
     * )
     *
     * @OA\Post(
     *     path="/users_task_count",
     *     summary="Returns all users and their total tasks (POST version for large form_data)",
     *     operationId="postUsersTaskCount",
     *     tags={"Users"},
     *     @OA\RequestBody(
     *         description="Request body for filtering users",
     *         @OA\JsonContent(
     *             @OA\Property(
     *                 property="filter",
     *                 type="string",
     *                 description="Filter results by string. Searches First Name, Last Name, Email, or Username."
     *             ),
     *             @OA\Property(
     *                 property="include_ids",
     *                 type="string",
     *                 description="Comma separated list of user IDs to include in the response. Eg. 1,2,3"
     *             ),
     *             @OA\Property(
     *                 property="assignable_for_task_id",
     *                 type="integer",
     *                 description="Task ID to get assignable users for"
     *             ),
     *             @OA\Property(
     *                 property="form_data",
     *                 type="object",
     *                 description="Form data used to evaluate rule expressions for task assignment"
     *             ),
     *         ),
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="List of users with task counts",
     *         @OA\JsonContent(
     *             type="object",
     *             @OA\Property(
     *                 property="data",
     *                 type="array",
     *                 @OA\Items(ref="#/components/schemas/users"),
     *             ),
     *             @OA\Property(
     *                 property="meta",
     *                 type="object",
     *                 ref="#/components/schemas/metadata",
     *             ),
     *         ),
     *     ),
     * )
     */
    public function getUsersTaskCount(Request $request)
    {
        $query = User::select('id', 'username', 'firstname', 'lastname');

        $filter = $request->input('filter', '');
        if (!empty($filter)) {
            $filter = '%' . $filter . '%';
            $query->where(function ($query) use ($filter) {
                $query->where('username', 'like', $filter)
                    ->orWhere('firstname', 'like', $filter)
                    ->orWhere('lastname', 'like', $filter);
            });
        }

        $include_ids = [];
        $applyAssignableFilter = false;
        $include_ids_string = $request->input('include_ids', '');
        if (!empty($include_ids_string)) {
            $include_ids = explode(',', $include_ids_string);
            $applyAssignableFilter = true;
        } elseif ($request->has('assignable_for_task_id')) {
            $processRequestToken = ProcessRequestToken::with(['process', 'processRequest'])
                ->findOrFail($request->input('assignable_for_task_id'));
            if (config('app.reassign_restrict_to_assignable_users')) {
                $applyAssignableFilter = true;
                $include_ids = $processRequestToken->process->getAssignableUsersByAssignmentType($processRequestToken);
                $bpmnAssignment = $processRequestToken->getBpmnDefinition()->getBpmnElementInstance()
                    ->getProperty('assignment', null);
                if ($bpmnAssignment === 'rule_expression') {
                    $include_ids = $processRequestToken->getAssigneesFromExpression($request->input('form_data', []));
                }
                if ($bpmnAssignment === 'process_variable' && $request->has('form_data')) {
                    $include_ids = $processRequestToken->getUsersFromProcessVariable($request->input('form_data'));
                }
            }
        }

        if ($applyAssignableFilter) {
            $query->whereIn('id', $include_ids);
        }

        // Reassign modal only: assignable_for_task_id is sent by getReassignUsers(), not by other
        // users_task_count consumers. Without this filter, the authenticated user can appear in the
        // dropdown and reassign the task to themselves (unnecessary logs and invalid UX). Assignment
        // rules and assignable user resolution above are unchanged; this only removes the session user
        // from the final list.
        if ($request->has('assignable_for_task_id')) {
            $query->where('id', '!=', $request->user()->id);
        }

        $response = $query
            ->where('is_system', false)
            ->where('status', 'ACTIVE')
            ->withCount('activeTasks')
            ->orderBy(
                $request->input('order_by', 'username'),
                $request->input('order_direction', 'ASC')
            )
            ->paginate(50);

        return new ApiCollection($response);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  id  $id
     * @return Response
     *
     *     @OA\Post(
     *     path="/users",
     *     summary="Save a new users",
     *     operationId="createUser",
     *     tags={"Users"},
     *     @OA\RequestBody(
     *       required=true,
     *       @OA\JsonContent(ref="#/components/schemas/usersEditable")
     *     ),
     *     @OA\Response(
     *         response=201,
     *         description="success",
     *         @OA\JsonContent(ref="#/components/schemas/users")
     *     ),
     *     @OA\Response(response=422, ref="#/components/responses/422"),
     * )
     */
    public function store(Request $request)
    {
        $request->validate(User::rules());

        $user = new User();
        $fields = $this->withoutAuthenticatorEnrollment($request->json()->all());
        // Enable this parameter if the parameter is not sent
        $fields['email_task_notification'] = $request->input('email_task_notification', true);

        if (isset($fields['password'])) {
            $fields['password'] = Hash::make($fields['password']);
            $fields['password_changed_at'] = Carbon::now()->toDateTimeString();

            // Remove login error message related to password expired if exists
            session()->forget('login-error');
        }

        $user->fill($fields);
        if (array_key_exists('cell', $fields)) {
            $response = $this->validateCellPhoneNumber($user, $fields['cell']);
            if ($response) {
                return $response;
            }
        }
        $user->setTimezoneAttribute($request->input('timezone', ''));
        $user->saveOrFail();
        // Register the Event
        UserCreated::dispatch($user->refresh());

        return new UserResource($user->refresh());
    }

    /**
     * Display the specified resource.
     *
     * @param  Request  $request
     * @return Response
     *
     *     @OA\Get(
     *     path="/users/{user_id}",
     *     summary="Get single user by ID",
     *     operationId="getUserById",
     *     tags={"Users"},
     *     @OA\Parameter(
     *         description="ID of user to return",
     *         in="path",
     *         name="user_id",
     *         required=true,
     *         @OA\Schema(
     *           type="integer",
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Successfully found the process",
     *         @OA\JsonContent(ref="#/components/schemas/users")
     *     ),
     *     @OA\Response(response=404, ref="#/components/responses/404"),
     * )
     */
    public function show(User $user)
    {
        if (!Auth::user()->can('view', $user) && !Auth::user()->can('create-projects')) {
            throw new AuthorizationException(__('Not authorized to update this user.'));
        }

        return new UserResource($user);
    }

    /**
     * Return the user's pinned nodes.
     *
     * @param  User $user
     * @return Response
     *
     *     @OA\Get(
     *     path="/users/{user_id}/get_pinned_controls",
     *     summary="Get the pinned BPMN elements of a specific user",
     *     operationId="getPinnnedControls",
     *     tags={"Users"},
     *     @OA\Parameter(
     *         description="ID of user to return the pinned nodes of",
     *         in="path",
     *         name="user_id",
     *         required=true,
     *         @OA\Schema(
     *           type="integer",
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Pinned nodes returned succesfully",
     *         @OA\JsonContent(ref="#/components/schemas/users")
     *     ),
     *     @OA\Response(response=404, ref="#/components/responses/404"),
     * )
     */
    public function getPinnnedControls(User $user)
    {
        $user = Auth::user();
        if (!$user->can('view', $user)) {
            throw new AuthorizationException(__('Not authorized to update this user.'));
        }

        $meta = $user->meta ? (array) $user->meta : [];

        return array_key_exists('pinnedControls', $meta)
            ? $meta['pinnedControls']
            : [];
    }

    /**
     * Update a user
     *
     * @param User $user
     * @param Request $request
     *
     * @return ResponseFactory|Response
     *
     *     @OA\Put(
     *     path="/users/{user_id}",
     *     summary="Update a user",
     *     operationId="updateUser",
     *     tags={"Users"},
     *     @OA\Parameter(
     *         description="ID of user to return",
     *         in="path",
     *         name="user_id",
     *         required=true,
     *         @OA\Schema(
     *           type="integer",
     *         )
     *     ),
     *     @OA\RequestBody(
     *       required=true,
     *       @OA\JsonContent(ref="#/components/schemas/usersEditable")
     *     ),
     *     @OA\Response(
     *         response=204,
     *         description="success",
     *     ),
     *     @OA\Response(response=404, ref="#/components/responses/404"),
     *     @OA\Response(response=422, ref="#/components/responses/422"),
     * )
     */
    public function update(User $user, Request $request)
    {
        $fields = $this->prepareUpdateFields($user, $request);
        $original = $user->getOriginal();
        $isLdapUser = isset($user->meta?->authenticationType)
            && $user->meta->authenticationType === 'ldap';
        $user->fill($fields);

        $authenticatedUser = Auth::user();
        $validationResponse = $this->resolveUserUpdateValidationResponse(
            $authenticatedUser,
            $user,
            $fields,
            $original,
            $isLdapUser
        );
        if ($validationResponse !== null) {
            return $validationResponse;
        }

        return $this->completeUserUpdate($user, $request, $fields, $original);
    }

    private function prepareUpdateFields(User $user, Request $request): array
    {
        $authenticatedUser = Auth::user();
        if (!$authenticatedUser->can('edit', $user)) {
            throw new AuthorizationException(__('Not authorized to update this user.'));
        }

        $fields = $this->withoutAuthenticatorEnrollment($request->json()->all());
        $isSelfServiceUpdate = $this->authorizeSelfServiceUpdate($authenticatedUser, $user, $fields);
        $isProfileFormUpdate = $authenticatedUser->id === $user->id
            && $request->header('X-ProcessMaker-Profile-Update') === '1';
        $mergeProfileMeta = $isSelfServiceUpdate || $isProfileFormUpdate;
        $rules = User::rules($user);
        if ($mergeProfileMeta) {
            $rules['meta'] = ['sometimes', 'array:disableRecommendations'];
            $rules['meta.disableRecommendations'] = ['sometimes', 'boolean'];
        }
        $request->validate($rules);
        if ($mergeProfileMeta) {
            $fields = $this->mergeProfileMeta($user, $fields);
        }
        if (isset($fields['password'])) {
            $fields['password'] = Hash::make($fields['password']);
            $fields['password_changed_at'] = Carbon::now()->toDateTimeString();

            // Remove login error message related to password expired if exists
            session()->forget('login-error');
        }

        return $fields;
    }

    private function validateContactUpdate(User $user, array $fields, ?string $originalEmail, bool $isLdapUser): ?Response
    {
        if (array_key_exists('cell', $fields)) {
            $response = $this->validateCellPhoneNumber($user, $fields['cell']);
            if ($response) {
                return $response;
            }
        }

        if ($fields['email'] === $originalEmail) {
            return null;
        }

        return $this->validateEmailChange($user, $fields['valpassword'] ?? null, $isLdapUser);
    }

    private function validateEmailChange(User $user, mixed $confirmationPassword, bool $isLdapUser): ?Response
    {
        $ssoUser = $isLdapUser || (class_exists(SsoUser::class) && SsoUser::where('user_id', $user->id)->exists());
        if ($ssoUser) {
            return response([
                'message' => __(
                    "The email can't be edited. This action is only available for SSO-synced users."
                ),
                'errors' => [
                    'email' => [
                        __(
                            "The email can't be edited. This action is only available for SSO-synced users."
                        ),
                    ],
                ],
            ], 422);
        }

        if ($confirmationPassword === null) {
            return response([
                'message' => __(
                    'A valid authentication is required for for update the email.'
                ),
                'errors' => [
                    'email' => [
                        __('The password is required.'),
                    ],
                ],
            ], 422);
        }

        return $this->validateBeforeChange(Auth::user(), $confirmationPassword) ?: null;
    }

    /**
     * Authorize and constrain self-service profile updates.
     */
    private function authorizeSelfServiceUpdate(User $authenticatedUser, User $targetUser, array $fields): bool
    {
        $isSelfServiceUpdate = $authenticatedUser->id === $targetUser->id
            && !$authenticatedUser->is_administrator
            && !$authenticatedUser->hasPermission('edit-users');

        if (!$isSelfServiceUpdate) {
            return false;
        }

        if (!$authenticatedUser->hasPermission('edit-personal-profile')) {
            throw new AuthorizationException(__('Not authorized to update this user.'));
        }

        $disallowedFields = array_diff(array_keys($fields), self::SELF_SERVICE_UPDATE_FIELDS);
        if ($disallowedFields !== []) {
            throw new AuthorizationException(__('Not authorized to update one or more user fields.'));
        }

        if (isset($fields['meta']) && is_array($fields['meta'])) {
            $disallowedMetaFields = array_diff(array_keys($fields['meta']), self::SELF_SERVICE_META_FIELDS);
            if ($disallowedMetaFields !== []) {
                throw new AuthorizationException(__('Not authorized to update one or more user fields.'));
            }
        }

        return true;
    }

    /**
     * Drop authenticator enrollment from profile create/update payloads.
     *
     * The column is not mass assignable. Enrollment is recorded only after a
     * verified authenticator code, and cleared only by the reset endpoint or
     * a username change. Admin edit posts the full user snapshot, so a stale
     * page must not be able to set or clear this lock.
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function withoutAuthenticatorEnrollment(array $fields): array
    {
        unset($fields['auth_app_configured_at']);

        return $fields;
    }

    /**
     * Merge profile preferences into the persisted server-managed values.
     */
    private function mergeProfileMeta(User $user, array $fields): array
    {
        $meta = (array) $user->meta;
        if (
            array_key_exists('meta', $fields)
            && array_key_exists('disableRecommendations', $fields['meta'])
        ) {
            if ($fields['meta']['disableRecommendations']) {
                $meta['disableRecommendations'] = true;
            } else {
                unset($meta['disableRecommendations']);
            }
        }
        $fields['meta'] = $meta ?: null;

        return $fields;
    }

    private function resolveUserUpdateValidationResponse(
        User $authenticatedUser,
        User $user,
        array $fields,
        array $original,
        bool $isLdapUser
    ) {
        $response = $this->selfServiceTwoFactorSensitiveUpdateBlocked(
            $authenticatedUser,
            $user,
            $fields,
            $original
        );
        if ($response !== null) {
            return $response;
        }

        return $this->validateContactUpdate($user, $fields, $original['email'], $isLdapUser);
    }

    private function selfServiceTwoFactorSensitiveUpdateBlocked(
        User $authenticatedUser,
        User $user,
        array $fields,
        array $original
    ) {
        if ($authenticatedUser->id !== $user->id || !$this->touchesTwoFactorDestinations($fields, $original)) {
            return null;
        }

        $twoFa = new TwoFactorAuthentication();
        if (!$twoFa->selfServiceUpdateRequiresTwoFactorCompletion($authenticatedUser)) {
            return null;
        }

        return response()->json([
            'message' => __('Two-factor authentication must be completed before updating 2FA preferences.'),
        ], 422);
    }

    private function touchesTwoFactorDestinations(array $fields, array $original): bool
    {
        if ($this->preferences2faChanged($fields, $original)) {
            return true;
        }

        if (array_key_exists('cell', $fields) && ($fields['cell'] ?? null) !== ($original['cell'] ?? null)) {
            return true;
        }

        return array_key_exists('email', $fields)
            && ($fields['email'] ?? null) !== ($original['email'] ?? null);
    }

    private function preferences2faChanged(array $fields, array $original): bool
    {
        if (!array_key_exists('preferences_2fa', $fields)) {
            return false;
        }

        $normalize = static function ($value): array {
            $items = is_array($value) ? $value : [];

            sort($items);

            return array_values($items);
        };

        return $normalize($fields['preferences_2fa'] ?? null)
            !== $normalize($original['preferences_2fa'] ?? null);
    }

    private function completeUserUpdate(User $user, Request $request, array $fields, array $original)
    {
        if (Auth::user()->is_administrator && $request->has('is_administrator')) {
            // user must be an admin to make another user an admin
            $user->is_administrator = $request->get('is_administrator');
        }

        if (empty($fields['meta'])) {
            $user->meta = null;
        }

        try {
            $user->saveOrFail();
        } catch (\Exception $e) {
            $slackExceptionClass = 'ProcessMaker\Packages\Connectors\Slack\Exceptions\SlackConfigurationException';

            if (class_exists($slackExceptionClass) && $e instanceof $slackExceptionClass) {
                return response([
                    'message' => $e->getMessage(),
                ], 422);
            }

            throw $e;
        }

        $changes = $user->getChanges();

        //Call new Event to store User Changes into LOG
        UserUpdated::dispatch($user, $changes, $original);
        try {
            if ($request->has('avatar')) {
                $this->uploadAvatar($user, $request);
            }
        } catch (\Exception $e) {
            return response([
                'message' => 'Error uploading avatar',
                'errors' => [
                    'avatar' => [
                        $e->getMessage(),
                    ],
                ],
            ], 422);
        }

        RecommendationEngine::handleUserSettingChanges($user, $original);

        return response([], 204);
    }

    /**
     * Validate the phone number for SMS two-factor authentication.
     *
     * @param User $user User to validate
     * @param mixed $number Number to validate
     */
    private function validateCellPhoneNumber(User $user, $number)
    {
        $methods = $user->getValid2FAPreferences();
        $hasSMS2FA = in_array(TwoFactorAuthentication::SMS, $methods);
        $isValid = !$hasSMS2FA || preg_match('/^[+\.0-9x\)\(\-\s\/]+$/', $number);
        if (!$isValid) {
            return response([
                'message' => __(
                    'A valid Cell phone number is required for SMS two-factor authentication.'
                ),
                'errors' => [
                    'cell' => [
                        __(
                            'A valid Cell phone number is required for SMS two-factor authentication.'
                        ),
                    ],
                ],
            ], 422);
        }

        return false;
    }

    /**
     * Validate the phone number for SMS two-factor authentication.
     *
     * @param User $user User to validate
     * @param mixed $password String to validate
     */
    private function validateBeforeChange(User $user, $password)
    {
        if (!Hash::check($password, $user->password)) {
            return response([
                'message' => __(
                    'A valid authentication is required for for update the email.'
                ),
                'errors' => [
                    'email' => [
                        __(
                            'The authentication is incorrect.'
                        ),
                    ],
                ],
            ], 422);
        }

        return false;
    }

    /**
     * Update a user's pinned BPMN elements on Modeler
     *
     * @param User $user
     * @param Request $request
     *
     * @return ResponseFactory|Response
     *
     *     @OA\Put(
     *     path="/users/{user_id}/update_pinned_controls",
     *     summary="Update a user's pinned BPMN elements on Modeler",
     *     operationId="updatePinnedControls",
     *     tags={"Users"},
     *     @OA\Parameter(
     *         description="ID of user to return",
     *         in="path",
     *         name="user_id",
     *         required=true,
     *         @OA\Schema(
     *           type="integer",
     *         )
     *     ),
     *     @OA\RequestBody(
     *       required=true,
     *       @OA\JsonContent(ref="#/components/schemas/usersEditable")
     *     ),
     *     @OA\Response(
     *         response=204,
     *         description="success",
     *     ),
     *     @OA\Response(response=404, ref="#/components/responses/404"),
     *     @OA\Response(response=422, ref="#/components/responses/422"),
     * )
     */
    public function updatePinnedControls(User $user, Request $request)
    {
        $user = Auth::user();
        if (!$user->can('edit', $user)) {
            throw new AuthorizationException(__('Not authorized to update this user.'));
        }

        if ($request->has('pinnedNodes')) {
            $meta = $user->meta ? (array) $user->meta : [];
            $meta['pinnedControls'] = $request->get('pinnedNodes');
            $user->meta = $meta;
        }

        $user->saveOrFail();

        return response([], 204);
    }

    /**
     * Update a user's groups
     *
     * @param User $user
     * @param Request $request
     *
     * @return ResponseFactory|Response
     *
     *     @OA\Put(
     *     path="/users/{user_id}/groups",
     *     summary="Set the groups a users belongs to",
     *     operationId="updateUserGroups",
     *     tags={"Users"},
     *     @OA\Parameter(
     *         description="ID of user",
     *         in="path",
     *         name="user_id",
     *         required=true,
     *         @OA\Schema(
     *           type="integer",
     *         )
     *     ),
     *     @OA\RequestBody(
     *       required=true,
     *       @OA\JsonContent(ref="#/components/schemas/updateUserGroups"),
     *     ),
     *     @OA\Response(
     *         response=204,
     *         description="success",
     *     ),
     *     ),
     *
     * @OA\Schema(
     *     schema="updateUserGroups",
     *     @OA\Property(
     *         property="groups",
     *         type="array",
     *         @OA\Items(type="integer", example=1)
     *     ),
     * ),
     */
    public function updateGroups(User $user, Request $request)
    {
        $data = [];
        if ($request->has('groups')) {
            if ($request->filled('groups')) {
                $groups = $request->input('groups');
                if (!is_array($groups)) {
                    $groups = array_map('intval', explode(',', $request->groups));
                }
                $data = $user->groups()->sync($groups);
            } else {
                $user->groups()->detach();
            }
        } else {
            return response([], 400);
        }
        event(new UserGroupMembershipUpdated($data, $user));

        return response([], 204);
    }

    /**
     * Delete a user
     *
     * @param User $user
     *
     * @return ResponseFactory|Response
     *
     *     @OA\Delete(
     *     path="/users/{user_id}",
     *     summary="Delete a user",
     *     operationId="deleteUser",
     *     tags={"Users"},
     *     @OA\Parameter(
     *         description="ID of user to delete",
     *         in="path",
     *         name="user_id",
     *         required=true,
     *         @OA\Schema(
     *           type="integer",
     *         )
     *     ),
     *     @OA\Response(
     *         response=204,
     *         description="success",
     *     ),
     *     @OA\Response(response=404, ref="#/components/responses/404"),
     * )
     */
    public function destroy(User $user)
    {
        try {
            $user->delete();
            // Register the Event
            UserDeleted::dispatch($user);

            return response([], 204);
        } catch (\Exception $e) {
            abort($e->getCode(), $e->getMessage());
        } catch (ReferentialIntegrityException $e) {
            abort($e->getCode(), $e->getMessage());
        }
    }

    /**
     * Upload file avatar
     *
     * @param User $user
     * @param Request $request
     *
     * @throws \Exception|\Throwable
     */
    private function uploadAvatar(User $user, Request $request)
    {
        if ($request->hasFile('avatar')) {
            $request->validate([
                'avatar' => [
                    'required',
                    'image',
                    'mimes:jpg,jpeg,png,gif',
                    'max:' . $this->avatarMaxUploadKilobytes(),
                ],
            ]);

            $user->addMedia($request->file('avatar'))
                ->toMediaCollection(User::COLLECTION_PROFILE, User::DISK_PROFILE);
            $user->avatar = $user->getAvatar();
            $user->saveOrFail();

            return;
        }

        $data = $request->all();

        if (!array_key_exists('avatar', $data)) {
            return;
        }

        $avatar = $data['avatar'];

        // if the avatar is an url (neither page nor file) we do not update the avatar
        if (is_string($avatar) && filter_var($avatar, FILTER_VALIDATE_URL)) {
            return;
        }

        // A bool value of false here set for the user's avatar indicates we're clearing
        // the avatar both by deleting the image itself from the filesystem and emptying
        // the "avatar" column for this user in the database
        if ($avatar === false) {
            $user->clearMediaCollection(User::COLLECTION_PROFILE);
            $user->setAttribute('avatar', '');
            $user->save();

            return;
        }

        if (is_string($avatar) && preg_match('/^data:image\/(\w+);base64,/', $avatar, $type)) {
            $base64 = substr($avatar, strpos($avatar, ',') + 1);
            $type = strtolower($type[1]); // jpg, png, gif

            if (!in_array($type, ['jpg', 'jpeg', 'gif', 'png', 'svg'], true)) {
                throw new \Exception('invalid image type');
            }

            // Validate base64 string
            if (!preg_match('/^[a-zA-Z0-9\/\r\n+]*={0,2}$/', $base64)) {
                throw new \Exception('invalid base64 string');
            }

            $imagePayload = base64_decode($base64, true);

            if ($imagePayload === false) {
                throw new \Exception('base64_decode failed');
            }

            // Validate image content
            if ($type === 'svg') {
                // For SVG files, validate against XSS
                if (
                    preg_match('/<script/i', $imagePayload) ||
                    preg_match('/on\w+\s*=/i', $imagePayload) ||
                    preg_match('/javascript:/i', $imagePayload) ||
                    preg_match('/data:/i', $imagePayload)
                ) {
                    throw new \Exception('SVG contains potentially malicious content');
                }
            } else {
                // For other image types, validate using getimagesize
                $imageInfo = @getimagesizefromstring($imagePayload);
                if ($imageInfo === false) {
                    throw new \Exception('invalid image content');
                }
            }

            $user->addMediaFromString($imagePayload)
                ->usingFileName("img.{$type}")
                ->toMediaCollection(User::COLLECTION_PROFILE, User::DISK_PROFILE);
        } elseif ($avatar !== null && $avatar !== '') {
            throw new \Exception('invalid avatar format');
        }

        $user->avatar = $user->getAvatar();
        $user->saveOrFail();
    }

    /**
     * Maximum avatar upload size for Laravel file validation (kilobytes).
     */
    private function avatarMaxUploadKilobytes(): int
    {
        $limit = config('app.settings.img_max_filesize_limit', '5M');
        $unit = strtoupper(substr((string) $limit, -1));
        $value = (int) substr((string) $limit, 0, -1);

        $bytes = match ($unit) {
            'G' => $value * 1024 * 1024 * 1024,
            'M' => $value * 1024 * 1024,
            'K' => $value * 1024,
            default => $value,
        };

        return (int) max(1, (int) floor($bytes / 1024));
    }

    /**
     * Reverses the soft delete of a user
     *
     * @param User $user
     *
     * @OA\Put(
     *     path="/users/restore",
     *     summary="Restore a soft deleted user",
     *     operationId="restoreUser",
     *     tags={"Users"},
     *     @OA\RequestBody(
     *       required=true,
     *       @OA\JsonContent(ref="#/components/schemas/restoreUser"),
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="success",
     *     ),
     * )
     * @OA\Schema(
     *     schema="restoreUser",
     *     @OA\Property(
     *          property="username",
     *          type="string",
     *          description="Username to restore",
     *     ),
     * ),
     */
    public function restore(Request $request)
    {
        $user = null;

        // Look through the request data for one of these
        // keys and search trashed users with the value
        foreach (['id', 'email', 'username'] as $input) {
            // If the key isn't present,
            // skip ahead
            if (!$request->has($input)) {
                continue;
            }

            // If we already found the user to
            // restore, skip ahead
            if ($user instanceof User) {
                continue;
            }

            // Otherwise, search trashed users
            // for the user to restore
            $user = User::onlyTrashed()->where($input, $request->input($input))
                ->first();
        }

        if ($user instanceof User) {
            $user->restore();

            // Register the Event
            UserRestored::dispatch($user);
        }

        return response([], 200);
    }

    public function deletedUsers(Request $request)
    {
        $query = User::query()->onlyTrashed();

        $filter = $request->input('filter', '');
        if (!empty($filter)) {
            $filter = '%' . $filter . '%';
            $query->where(function ($query) use ($filter) {
                $query->Where('username', 'like', $filter)
                    ->orWhere('firstname', 'like', $filter)
                    ->orWhere('lastname', 'like', $filter)
                    ->orWhere('email', 'like', $filter);
            });
        }

        $order_by = 'username';
        $order_direction = 'ASC';

        if ($request->has('order_by')) {
            $order_by = $request->input('order_by');
        }

        if ($request->has('order_direction')) {
            $order_direction = $request->input('order_direction');
        }

        $response =
            $query->orderBy(
                $request->input('order_by', $order_by),
                $request->input('order_direction', $order_direction)
            )
            ->paginate($request->input('per_page', 10));

        // return $deletedUsers;
        return new ApiCollection($response);
    }

    /**
     * Get filter configuration.
     *
     * @param string $name
     * @return Response
     *
     * @OA\Get(
     *     path="/users/get_filter_configuration/{name}",
     *     summary="Get filter configuration by name",
     *     operationId="getFilterConfiguration",
     *     tags={"Users"},
     *     @OA\Parameter(
     *         in="path",
     *         name="name",
     *         required=true,
     *         @OA\Schema(
     *           type="string",
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Success",
     *         @OA\JsonContent(ref="#/components/schemas/users")
     *     ),
     *     @OA\Response(response=404, ref="#/components/responses/404"),
     * )
     */
    public function getFilterConfiguration(String $name, Request $request)
    {
        $filter = SaveSession::getConfigFilter($name, $request->user());

        return response(['data' => $filter], 200);
    }

    /**
     * Store filter configuration.
     *
     * @param string $name
     * @param Request $request
     * @return Response
     *
     * @OA\Get(
     *     path="/users/store_filter_configuration/{name}",
     *     summary="Store filter configuration by name",
     *     operationId="storeFilterConfiguration",
     *     tags={"Users"},
     *     @OA\Parameter(
     *         in="path",
     *         name="name",
     *         required=true,
     *         @OA\Schema(
     *           type="string",
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Success",
     *         @OA\JsonContent(ref="#/components/schemas/users")
     *     ),
     *     @OA\Response(response=404, ref="#/components/responses/404"),
     * )
     */
    public function storeFilterConfiguration(String $name, Request $request)
    {
        $filter = SaveSession::setConfigFilter($name, $request->user(), $request->json()->all());

        return response(['data' => $filter], 200);
    }

    public function updateLanguage(Request $request)
    {
        if (Auth::user()->is_system) {
            Cache::put('LANGUAGE_ANON_WEBENTRY', $request->input('language'), 15);

            return response([], 204);
        }

        $user = Auth::user();
        $original = $user->getOriginal();
        $user->language = $request->input('language')['code'];
        $user->saveOrFail();
        $changes = $user->getChanges();

        //Call new Event to store User Changes into LOG
        UserUpdated::dispatch($user, $changes, $original);

        RecommendationEngine::handleUserSettingChanges($user, $original);

        return response([], 204);
    }

    public function resetAuthApp(User $user)
    {
        if (!Auth::user()->can('edit', $user)) {
            throw new AuthorizationException(__('Not authorized to update this user.'));
        }

        if (!$user->hasAuthAppConfigured() && empty($user->two_factor_secret)) {
            return response([
                'message' => __('Authenticator app is not configured for this user.'),
            ], 422);
        }

        $original = $user->getOriginal();
        $user->auth_app_configured_at = null;
        $user->two_factor_secret = null;
        $user->saveOrFail();

        UserUpdated::dispatch($user, $user->getChanges(), $original);

        return response([
            'message' => __('Authenticator app reset successfully.'),
            'auth_app_configured_at' => null,
        ]);
    }
}
