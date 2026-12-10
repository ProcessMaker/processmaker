<?php

namespace ProcessMaker\Http\Controllers\Api;

use DB;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use ProcessMaker\Cache\Settings\SettingCacheFactory;
use ProcessMaker\Events\SettingsUpdated;
use ProcessMaker\Http\Controllers\Controller;
use ProcessMaker\Http\Resources\ApiCollection;
use ProcessMaker\Http\Resources\ApiResource;
use ProcessMaker\Jobs\ImportSettings;
use ProcessMaker\Models\Group;
use ProcessMaker\Models\Setting;
use ProcessMaker\Models\SettingsMenus;
use Throwable;

class SettingController extends Controller
{
    private $fields = [
        'id',
        'key',
        'config',
        'name',
        'helper',
        'group',
        'group_id',
        'format',
        'created_at',
        'updated_at',
    ];

    /**
     * A whitelist of attributes that should not be
     * sanitized by our SanitizeInput middleware.
     *
     * @var array
     */
    public $doNotSanitize = [];

    public function groups(Request $request)
    {
        $query = Setting::query();

        $query->select('group')->groupBy('group');

        $filter = $request->input('filter', '');
        if (!empty($filter)) {
            $query->filterGroups($filter);
        }

        $pmql = $request->input('pmql', '');
        if (!empty($pmql)) {
            try {
                $query->pmql($pmql);
            } catch (\ProcessMaker\Query\SyntaxError $e) {
                return response(['error' => 'PMQL error'], 400);
            }
        }

        $query->notHidden();

        $orderBy = 'group';
        $orderDirection = 'ASC';

        if ($request->has('order_by') && in_array($request->input('order_by'), $this->fields)) {
            $orderBy = $request->input('order_by');
        }

        if ($request->has('order_direction')) {
            $orderDirection = $request->input('order_direction');
        }

        $response = $query->orderBy($orderBy, $orderDirection)
            ->paginate($request->input('per_page', 1000));

        return new ApiCollection($response);
    }

    public function menuGroup(Request $request)
    {
        $query = SettingsMenus::query();

        $query->select('id', 'menu_group', 'ui', 'menu_group_order');

        $orderBy = 'menu_group';
        $orderDirection = 'ASC';

        if ($request->has('order_by')) {
            $orderBy = $request->input('order_by');
        }

        if ($request->has('order_direction')) {
            $orderDirection = $request->input('order_direction');
        }

        $response = $query->orderBy($orderBy, $orderDirection)
            ->paginate($request->input('per_page', 10));

        $response->map(function ($item) {
            $item->groups = Setting::groupsByMenu($item->id);

            return $item;
        });

        return new ApiCollection($response);
    }

    public function buttons($group)
    {
        $buttons = Setting::where('group', $group)
            ->where('hidden', true)
            ->where('format', 'button')
            ->get()
            ->toArray();
        foreach ($buttons as $i => $button) {
            $buttons[$i]['ui'] = \is_string($button['ui']) ? json_decode($button['ui']) : $button['ui'];
        }

        return $buttons;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     *
     *     @OA\Get(
     *     path="/settings",
     *     summary="Returns all settings",
     *     operationId="getSettings",
     *     tags={"Settings"},
     *     @OA\Parameter(ref="#/components/parameters/filter"),
     *     @OA\Parameter(ref="#/components/parameters/order_by"),
     *     @OA\Parameter(ref="#/components/parameters/order_direction"),
     *     @OA\Parameter(ref="#/components/parameters/per_page"),
     *     @OA\Parameter(ref="#/components/parameters/include"),
     *
     *     @OA\Response(
     *         response=200,
     *         description="list of settings",
     *         @OA\JsonContent(
     *             type="object",
     *             @OA\Property(
     *                 property="data",
     *                 type="array",
     *                 @OA\Items(ref="#/components/schemas/settings"),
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
        $query = Setting::query();

        $group = $request->input('group');
        if (!empty($group)) {
            if ($group === 'System') {
                $query->whereNull('group');
            } else {
                $query->where('group', $group);
            }
        }

        $filter = $request->input('filter', '');
        if (!empty($filter)) {
            $query->filter($filter);
        }

        $pmql = $request->input('pmql', '');
        if (!empty($pmql)) {
            try {
                $query->pmql($pmql);
            } catch (\ProcessMaker\Query\SyntaxError $e) {
                return response(['error' => 'PMQL error'], 400);
            }
        }

        $query->notHidden();

        $orderBy = 'name';
        $orderDirection = 'ASC';

        if ($request->has('order_by') && in_array($request->input('order_by'), $this->fields)) {
            $orderBy = $request->input('order_by');
        }

        if ($request->has('order_direction')) {
            $orderDirection = $request->input('order_direction');
        }

        $response = $query->orderBy(DB::raw("CAST(ui->>'$.order' AS UNSIGNED)"), 'asc')->orderBy($orderBy, $orderDirection)
            ->paginate($request->input('per_page', 25));

        $response->getCollection()->transform(function (Setting $setting) {
            if ($setting->key === Setting::SESSION_LIFETIME_KEY) {
                $setting->ui = (object) array_merge(
                    (array) ($setting->ui ?? []),
                    ['min' => Setting::minimumSessionLifetime()]
                );
            }

            return $setting;
        });

        return new ApiCollection($response);
    }

    /**
     * Update a setting
     *
     * @param Setting $setting
     * @param Request $request
     *
     * @return ResponseFactory|Response
     *
     *     @OA\Put(
     *     path="/settings/{setting_id}",
     *     summary="Update a setting",
     *     operationId="updateSetting",
     *     tags={"Settings"},
     *     @OA\Parameter(
     *         description="ID of setting to return",
     *         in="path",
     *         name="setting_id",
     *         required=true,
     *         @OA\Schema(
     *           type="integer",
     *         )
     *     ),
     *     @OA\RequestBody(
     *       required=true,
     *       @OA\JsonContent(ref="#/components/schemas/settingsEditable")
     *     ),
     *     @OA\Response(
     *         response=204,
     *         description="success",
     *     ),
     *     @OA\Response(response=404, ref="#/components/responses/404"),
     *     @OA\Response(response=422, ref="#/components/responses/422"),
     * )
     */
    public function update(Setting $setting, Request $request)
    {
        $this->validateWhiteListURL($request);
        $request->validate(Setting::rules($setting, $request->input('key') == 'users.properties'), Setting::messages());
        $setting->config = $request->input('config');
        $original = array_intersect_key($setting->getOriginal(), $setting->getDirty());
        $setting->save();

        if ($setting->key === 'password-policies.2fa_enabled') {
            // Update all groups with the new 2FA setting
            Group::where('enabled_2fa', '!=', $setting->config)
                ->update(['enabled_2fa' => $setting->config]);
        }

        // Register the Event
        SettingsUpdated::dispatch($setting, $setting->getChanges(), $original);

        // Store the setting in the cache
        $settingCache = SettingCacheFactory::getSettingsCache();
        //create key
        $key = $settingCache->createKey([
            'key' => $setting->key,
        ]);
        // set to cache with key and setting
        $settingCache->set($key, $setting->refresh());

        return response([], 204);
    }

    public function store(Request $request)
    {
        $setting = new Setting();

        try {
            $this->validateWhiteListURL($request);
            $payload = $request->json()->all();
            $format = $payload['format'] ?? null;
            $isPublic = (bool) data_get($payload, 'ui.is_public', false);
            if ($format === 'file' || $isPublic) {
                $this->assertSafeStorageName((string) ($payload['key'] ?? ''), 'key');
            }

            $setting->fill($payload);
            $setting->saveOrFail();

            return response([], 201);
        } catch (QueryException $e) {
            // Check for duplicate entry error code
            if ($e->errorInfo[1] == 1062) {
                return response()->json([
                    'message' => 'The "Site Name" you\'re trying to add already exists. Please select a different name or review the existing entries to avoid duplication.',
                ], 409);
            }

            // Handle other query exceptions
            return response()->json(['message' => 'An error occurred while saving the setting.'], 500);
        }
    }

    /**
     * Validate the white list URL
     *
     * @param Request $request
     * @return void
     */
    private function validateWhiteListURL(Request $request)
    {
        if (strpos($request->input('key'), 'white_list.') === 0 || strpos($request->input('key'), 'white_list_frame.') === 0) {
            $request->validate([
                'config' => [
                    'required',
                    validateURL(),
                ],
            ]);
        }
    }

    public function destroy(Setting $setting)
    {
        $setting->delete();

        return response([], 204);
    }

    public function import(Request $request)
    {
        $content = $request->file('file')->get();

        try {
            $imported = (new ImportSettings($content))->handle();
        } catch (Throwable $e) {
            return response([
                'error' => $e->getMessage(),
            ], 400);
        }

        return [
            'data' => $imported,
            'meta' => [
                'count' => $imported->count(),
                'total' => $imported->count(),
            ],
        ];
    }

    public function upload(Request $request)
    {
        if (!Auth::user()->is_administrator) {
            throw new AuthorizationException(__('Not authorized to complete this request.'));
        }

        $settingKey = $request->input('setting_key');
        $setting = Setting::byKey($settingKey);
        $file = $request->file('file');
        $validationError = null;

        if (!$setting || $setting->format !== 'file') {
            $validationError = 'The selected setting is not a file setting.';
        } elseif (!$file instanceof UploadedFile) {
            $validationError = 'No file was provided.';
        } else {
            $setting = $setting->refresh();
            $this->assertSafeStorageName($settingKey, 'setting_key');
            $validationError = $this->validateSettingFile($setting, $file);
            if ($validationError === null) {
                $this->uploadFile($setting, $request, 'file', $settingKey, 'settings');
            }
        }

        if ($validationError !== null) {
            return response()->json(['message' => $validationError], 422);
        }

        return response()->json(['message' => 'File uploaded.']);
    }

    private function validateSettingFile(Setting $setting, UploadedFile $file): ?string
    {
        $ui = (array) ($setting->ui ?? []);
        $allowedExtensions = $ui['allowed_extensions'] ?? null;
        $allowedMimeTypes = $ui['mime_types_allowed'] ?? null;
        $extension = strtolower($file->getClientOriginalExtension());
        $mimeType = strtolower((string) $file->getMimeType());
        $validationError = null;

        if (in_array($extension, config('files.dangerous_settings_extensions', []), true)) {
            $validationError = 'The file extension is not allowed for settings.';
        } elseif (in_array($mimeType, config('files.dangerous_settings_mime_types', []), true)) {
            $validationError = 'The file MIME type is not allowed for settings.';
        } elseif (!is_array($allowedExtensions) || $allowedExtensions === []) {
            $validationError = 'The file setting is missing allowed_extensions.';
        } elseif (!is_array($allowedMimeTypes) || $allowedMimeTypes === []) {
            $validationError = 'The file setting is missing mime_types_allowed.';
        } else {
            $allowedExtensions = array_map('strtolower', $allowedExtensions);
            $allowedMimeTypes = array_map('strtolower', $allowedMimeTypes);

            if (!in_array($extension, $allowedExtensions, true)) {
                $validationError = 'The file extension is not allowed for this setting.';
            } elseif (!in_array($mimeType, $allowedMimeTypes, true)) {
                $validationError = 'The file MIME type is not allowed for this setting.';
            }
        }

        return $validationError;
    }

    private function assertSafeStorageName(string $name, string $field): void
    {
        if ($name === '' || preg_match('/\A[A-Za-z0-9._-]+\z/D', $name) !== 1) {
            throw ValidationException::withMessages([
                $field => ['The setting storage name is invalid.'],
            ]);
        }

        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (in_array($extension, config('files.dangerous_settings_extensions', []), true)) {
            throw ValidationException::withMessages([
                $field => ['The setting storage name uses a blocked extension.'],
            ]);
        }
    }

    private function uploadFile(Setting $setting, Request $request, $filename, $collectionName, $diskName)
    {
        if (!$request->hasFile($filename)) {
            return;
        }

        $storageName = $this->getSafeStorageName($collectionName);
        $isPublic = $setting->ui->is_public ?? false;
        $disk = $isPublic ? 'settings' : 'private_settings';
        Storage::disk($disk)->put($storageName, $request->file($filename)->getContent());

        $this->copySettingFile($setting, $storageName);
        $this->dispatchSettingEvent($setting);
    }

    private function getSafeStorageName($collectionName): string
    {
        $storageName = basename((string) $collectionName);
        if ($storageName !== $collectionName) {
            throw ValidationException::withMessages([
                'setting_key' => ['The setting storage name is invalid.'],
            ]);
        }

        $this->assertSafeStorageName($storageName, 'setting_key');

        return $storageName;
    }

    private function copySettingFile(Setting $setting, string $storageName): void
    {
        if (!property_exists($setting->ui, 'copy_to') || !$setting->ui->copy_to) {
            return;
        }

        $mustache = app(\Mustache_Engine::class);
        $settings = Setting::all();
        $settingsData = [];
        foreach ($settings as $item) {
            $settingsData[str_replace('.', '_', $item->key)] = $item->config;
        }
        $copyTo = $mustache->render(str_replace('.', '_', $setting->ui->copy_to), $settingsData);
        if ($copyTo) {
            $this->createStoragePathIfNotExists(storage_path($copyTo));
            copy(
                storage_path('app/private/settings/') . $storageName,
                // Saving upload file into storage folder
                // Note: $copyTo MUST always be a relative path
                storage_path($copyTo)
            );
        }
    }

    private function dispatchSettingEvent(Setting $setting): void
    {
        if (!property_exists($setting->ui, 'dispatch_event') || !$setting->ui->dispatch_event) {
            return;
        }

        $eventClass = $setting->ui->dispatch_event;
        event(new $eventClass($setting));
    }

    private function createStoragePathIfNotExists($path)
    {
        $dir = pathinfo($path, PATHINFO_DIRNAME);
        if (!file_exists($dir)) {
            mkdir($dir, 0755, true);
        }
    }
}
