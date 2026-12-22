<?php

namespace ProcessMaker\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use ProcessMaker\Events\ScriptCreated;
use ProcessMaker\Events\ScriptDeleted;
use ProcessMaker\Events\ScriptDuplicated;
use ProcessMaker\Events\ScriptUpdated;
use ProcessMaker\Http\Controllers\Controller;
use ProcessMaker\Http\Resources\ApiCollection;
use ProcessMaker\Http\Resources\Script as ScriptResource;
use ProcessMaker\Jobs\ExecuteScript;
use ProcessMaker\Jobs\TestScript;
use ProcessMaker\Models\ProcessRequestToken;
use ProcessMaker\Models\Script;
use ProcessMaker\Models\ScriptCategory;
use ProcessMaker\Models\User;
use ProcessMaker\Query\SyntaxError;
use ProcessMaker\Services\ScriptMicroserviceCallbackRegistry;
use ProcessMaker\Services\ScriptMicroserviceService;
use ProcessMaker\Traits\ProjectAssetTrait;

class ScriptController extends Controller
{
    use ProjectAssetTrait;

    /**
     * A whitelist of attributes that should not be
     * sanitized by our SanitizeInput middleware.
     *
     * @var array
     */
    public $doNotSanitize = [
        'code',
    ];

    /**
     * Get a list of scripts in a process.
     *
     * @param Process $process
     *
     * @return ResponseFactory|Response
     *
     *
     *     @OA\Get(
     *     path="/scripts",
     *     summary="Returns all scripts that the user has access to",
     *     operationId="getScripts",
     *     tags={"Scripts"},
     *     @OA\Parameter(ref="#/components/parameters/filter"),
     *     @OA\Parameter(ref="#/components/parameters/order_by"),
     *     @OA\Parameter(ref="#/components/parameters/order_direction"),
     *     @OA\Parameter(ref="#/components/parameters/per_page"),
     *     @OA\Parameter(ref="#/components/parameters/include"),
     *
     *     @OA\Response(
     *         response=200,
     *         description="list of scripts",
     *         @OA\JsonContent(
     *             type="object",
     *             @OA\Property(
     *                 property="data",
     *                 type="array",
     *                 @OA\Items(ref="#/components/schemas/scripts"),
     *             ),
     *             @OA\Property(
     *                 property="meta",
     *                 type="object",
     *                 @OA\Schema(ref="#/components/schemas/metadata"),
     *             ),
     *         ),
     *     ),
     * )
     */
    public function index(Request $request)
    {
        // Do not return results when a key is set. Those are for connectors.
        $query = Script::nonSystem()
                    ->select('scripts.*')
                    ->leftJoin('script_categories as category', 'scripts.script_category_id', '=', 'category.id')
                    ->where('key', null);

        $include = $request->input('include', '');

        if ($include) {
            $include = explode(',', $include);
            $count = array_search('categoryCount', $include);
            if ($count !== false) {
                unset($include[$count]);
                $query->withCount('category');
            }
            if ($include) {
                $query->with($include);
            }
        }

        $filter = $request->input('filter', '');
        $isSelectList = $request->input('selectList', '');
        if (!empty($filter)) {
            $filter = '%' . $filter . '%';
            if (!$isSelectList) {
                $query->where(function ($query) use ($filter) {
                    $query->Where('title', 'like', $filter)
                        ->orWhere('description', 'like', $filter)
                        ->orWhere('language', 'like', $filter)
                        ->orWhereIn('scripts.id', function ($qry) use ($filter) {
                            $qry->select('assignable_id')
                                ->from('category_assignments')
                                ->leftJoin('script_categories', function ($join) {
                                    $join->on('script_categories.id', '=', 'category_assignments.category_id');
                                    $join->where('category_assignments.category_type', '=', ScriptCategory::class);
                                    $join->where('category_assignments.assignable_type', '=', Script::class);
                                })
                                ->where('script_categories.name', 'like', $filter);
                        });
                });
            } else {
                $query->where(function ($query) use ($filter) {
                    $query->Where('title', 'like', $filter);
                });
            }
        }

        $pmql = $request->input('pmql', '');
        if (!empty($pmql)) {
            try {
                $query->pmql($pmql);
            } catch (SyntaxError $e) {
                return response(['message' => __('Your PMQL contains invalid syntax.')], 400);
            }
        }

        $response =
            $query->orderBy(
                $request->input('order_by', 'title'),
                $request->input('order_direction', 'ASC')
            )
            ->paginate($request->input('per_page', 10));

        return new ApiCollection($response);
    }

    /**
     * Previews executing a script, with sample data/config data
     *
     * @OA\Post(
     *     path="/scripts/{script_id}/preview",
     *     summary="Test script code without saving it",
     *     operationId="previewScript",
     *     tags={"Scripts"},
     *         @OA\Parameter(
     *             name="script_id",
     *             in="path",
     *             @OA\Schema(type="integer"),
     *             required=true,
     *         ),
     *         @OA\RequestBody(
     *           @OA\JsonContent(
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *             ),
     *             @OA\Property(
     *                 property="config",
     *                 type="object",
     *             ),
     *             @OA\Property(
     *                 property="code",
     *                 type="string",
     *             ),
     *             @OA\Property(
     *                 property="nonce",
     *                 type="string",
     *             ),
     *             @OA\Property(
     *                 property="run_in_process",
     *                 type="boolean",
     *                 description="When true (and Core Service Task enabled), preview via in-process PHP runner instead of Docker/microservice. Also auto-enabled when the script has allow_in_process=true.",
     *             ),
     *           ),
     *         ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="success if the script was queued",
     *         ),
     *     ),
     * )
     */
    public function preview(Request $request, Script $script)
    {
        $data = $this->getRequestArray($request->get('data'));
        $config = $this->getRequestArray($request->get('config'));
        $code = $request->get('code');
        $nonce = $request->get('nonce');
        $runInProcess = $this->shouldPreviewInProcess($request, $script);

        TestScript::dispatch($script, $request->user(), $code, $data, $config, $nonce, $runInProcess)->onQueue('bpmn');

        return ['status' => 'success', 'run_in_process' => $runInProcess];
    }

    /**
     * Decide if script preview should use Core Service Task in-process runner.
     */
    private function shouldPreviewInProcess(Request $request, Script $script): bool
    {
        if (!config('core-service-task.enabled') || strtolower((string) $script->language) !== 'php') {
            return false;
        }

        if ($request->boolean('run_in_process')) {
            return true;
        }

        return (bool) $script->allow_in_process;
    }

    /**
     * Executes a script, with sample data/config data
     *
     * @OA\Post(
     *     path="/scripts/execute/{script_id}",
     *     summary="Execute script",
     *     operationId="executeScript",
     *     tags={"Scripts"},
     *         @OA\Parameter(
     *             name="script_id",
     *             in="path",
     *             @OA\Schema(type="integer"),
     *             required=true,
     *         ),
     *         @OA\RequestBody(
     *           @OA\JsonContent(
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *             ),
     *             @OA\Property(
     *                 property="config",
     *                 type="object",
     *             ),
     *             @OA\Property(
     *                 property="sync",
     *                 type="boolean",
     *             ),
     *           ),
     *         ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="success if the script was queued",
     *         @OA\JsonContent(ref="#/components/schemas/scriptsPreview")
     *     ),
     * )
     */
    public function execute(Request $request, ...$scriptKey)
    {
        $script = count($scriptKey) === 1 && is_numeric($scriptKey[0]) ? Script::find($scriptKey[0]) : Script::where('key', implode('/', $scriptKey))->first();
        $this->authorize('execute', $script);
        if ($request->task_id) {
            $processRequest = ProcessRequestToken::findOrFail($request->task_id)->processRequest;
            $script = $script->versionFor($processRequest);
        }
        $data = $this->getRequestArray($request->get('data'));
        $config = $this->getRequestArray($request->get('config'));
        $watcher = $request->get('watcher', uniqid('scr', true));
        $code = $script->code;

        if ($request->get('sync') === true) {
            return (new ExecuteScript($script, $request->user(), $code, $data, $watcher, $config, true))->handle();
        } else {
            ExecuteScript::dispatch($script, $request->user(), $code, $data, $watcher, $config)->onQueue('bpmn');
        }

        return ['status' => 'success', 'key' => $watcher];
    }

    /**
     * Get the response of a script execution
     *
     *     @OA\Get(
     *     path="/scripts/execution/{key}",
     *     summary="Get the response of a script execution by execution key",
     *     operationId="getScriptExecutionResponse",
     *     tags={"Scripts"},
     *
     *     @OA\Parameter(
     *         name="key",
     *         in="path",
     *         @OA\Schema(type="string"),
     *         required=true,
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="response of a script execution",
     *         @OA\JsonContent(),
     *     ),
     * )
     */
    public function execution($key)
    {
        return response()->json(Cache::get("srn.{$key}"));
    }

    public function microserviceExecution(Request $request)
    {
        $scriptMicroserviceService = new ScriptMicroserviceService();
        $scriptMicroserviceService->handle(
            $request,
            $request->attributes->get(ScriptMicroserviceCallbackRegistry::REQUEST_ATTRIBUTE)
        );
    }

    /**
     * Get a single script in a process.
     *
     * @param Script $script
     *
     * @return ResponseFactory|Response
     *
     *     @OA\Get(
     *     path="/scripts/{script_id}",
     *     summary="Get single script by ID",
     *     operationId="getScriptsById",
     *     tags={"Scripts"},
     *     @OA\Parameter(
     *         description="ID of script to return",
     *         in="path",
     *         name="script_id",
     *         required=true,
     *         @OA\Schema(
     *           type="string",
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Successfully found the script",
     *         @OA\JsonContent(ref="#/components/schemas/scripts")
     *     ),
     * )
     */
    public function show(Script $script)
    {
        return new ScriptResource($script);
    }

    /**
     * Create a new script in a process.
     *
     * @param Request $request
     *
     * @return ResponseFactory|Response
     *
     *     @OA\Post(
     *     path="/scripts",
     *     summary="Save a new script",
     *     operationId="createScript",
     *     tags={"Scripts"},
     *     @OA\RequestBody(
     *       required=true,
     *       @OA\JsonContent(ref="#/components/schemas/scriptsEditable")
     *     ),
     *     @OA\Response(
     *         response=201,
     *         description="success",
     *         @OA\JsonContent(ref="#/components/schemas/scripts")
     *     ),
     * )
     */
    public function store(Request $request)
    {
        $this->authorizeModulesExecution($request);
        $request->validate(Script::rules());
        $script = new Script();
        $script->fill($request->input());
        $script->saveOrFail();
        $script->syncProjectAsset($request, Script::class);

        $changes = $script->getChanges();
        //Creating temporary Key to store multiple id categories
        $changes['tmp_script_category_id'] = $request->input('script_category_id');

        self::clearAndRebuildUserProjectAssetsCache();

        ScriptCreated::dispatch($script, $changes);

        return new ScriptResource($script);
    }

    /**
     * Update a script in a process.
     *
     * @param Process $process
     * @param Script $script
     * @param Request $request
     *
     * @return ResponseFactory|Response
     *
     *     @OA\Put(
     *     path="/scripts/{script_id}",
     *     summary="Update a script",
     *     operationId="updateScript",
     *     tags={"Scripts"},
     *     @OA\Parameter(
     *         description="ID of script to return",
     *         in="path",
     *         name="script_id",
     *         required=true,
     *         @OA\Schema(
     *           type="string",
     *         )
     *     ),
     *     @OA\RequestBody(
     *       required=true,
     *       @OA\JsonContent(ref="#/components/schemas/scriptsEditable")
     *     ),
     *     @OA\Response(
     *         response=204,
     *         description="success",
     *     ),
     * )
     */
    public function update(Script $script, Request $request)
    {
        $this->authorizeModulesExecution($request, $script);
        $request->validate(Script::rules($script));
        $script->fill($request->input());
        $original = array_intersect_key($script->getOriginal(), $script->getDirty());
        //Creating temporary Key to store multiple id categories
        $original['tmp_script_category_id'] = $script->script_category_id;
        $script->saveOrFail();
        $script->syncProjectAsset($request, Script::class);

        $changes = $script->getChanges();
        //Creating temporary Key to store multiple id categories
        $changes['tmp_script_category_id'] = $request->input('script_category_id');
        ScriptUpdated::dispatch($script, $changes, $original);

        return response($request, 204);
    }

    private function authorizeModulesExecution(Request $request, ?Script $script = null): void
    {
        $executionMode = $request->input('execution_mode', $script?->execution_mode);
        if ($executionMode !== Script::EXECUTION_MODE_MODULES) {
            return;
        }

        if ($this->canUseModules($request)) {
            return;
        }

        $request->merge(['execution_mode' => Script::EXECUTION_MODE_BARE]);
    }

    /**
     * Update a draft script.
     *
     * @param Script $script
     * @param Request $request
     *
     * @return ResponseFactory|Response
     *
     *     @OA\Put(
     *     path="/scripts/{script_id}/draft",
     *     summary="Update a draft script",
     *     operationId="updateDraftScript",
     *     tags={"Scripts"},
     *     @OA\Parameter(
     *         description="ID of script to return",
     *         in="path",
     *         name="script_id",
     *         required=true,
     *         @OA\Schema(
     *           type="string",
     *         )
     *     ),
     *     @OA\RequestBody(
     *       required=true,
     *       @OA\JsonContent(ref="#/components/schemas/scriptsEditable")
     *     ),
     *     @OA\Response(
     *         response=204,
     *         description="success",
     *     ),
     * )
     */
    public function draft(Script $script, Request $request)
    {
        $request->validate(Script::rules($script));

        $script->fill(['code' => $request->code]);
        $script->saveDraft();

        return response($request, 204);
    }

    /**
     * Duplicate a Script.
     *
     * @param Script $script
     * @param Request $request
     *
     * @return ResponseFactory|Response
     *
     *     @OA\Put(
     *     path="/scripts/{scripts_id}/duplicate",
     *     summary="duplicate a script",
     *     operationId="duplicateScript",
     *     tags={"Scripts"},
     *     @OA\Parameter(
     *         description="ID of script to return",
     *         in="path",
     *         name="scripts_id",
     *         required=true,
     *         @OA\Schema(
     *           type="string",
     *         )
     *     ),
     *     @OA\RequestBody(
     *       required=true,
     *       @OA\JsonContent(ref="#/components/schemas/scriptsEditable")
     *     ),
     *     @OA\Response(
     *         response=201,
     *         description="success",
     *         @OA\JsonContent(ref="#/components/schemas/scripts")
     *     ),
     * )
     */
    public function duplicate(Script $script, Request $request)
    {
        $this->authorizeModulesExecution($request, $script);
        $request->validate(Script::rules());
        $newScript = new Script();

        $exclude = ['id', 'uuid', 'created_at', 'updated_at'];
        foreach ($script->getAttributes() as $attribute => $value) {
            if (!in_array($attribute, $exclude)) {
                $newScript->{$attribute} = $script->{$attribute};
            }
        }

        if ($request->has('title')) {
            $newScript->title = $request->input('title');
        }

        if ($request->has('description')) {
            $newScript->description = $request->input('description');
        }

        $newScript->execution_mode = $request->input(
            'execution_mode',
            $script->execution_mode === Script::EXECUTION_MODE_MODULES
                && $this->canUseModules($request)
                ? Script::EXECUTION_MODE_MODULES
                : Script::EXECUTION_MODE_BARE
        );
        $newScript->saveOrFail();
        ScriptDuplicated::dispatch($newScript, $newScript->getChanges());

        return new ScriptResource($newScript);
    }

    private function canUseModules(Request $request): bool
    {
        return (bool) (
            $request->user()?->is_administrator
            || $request->user()?->can('run-in-process-modules')
        );
    }

    /**
     * Delete a script in a process.
     *
     * @param Script $script
     *
     * @return ResponseFactory|Response
     *
     *     @OA\Delete(
     *     path="/scripts/{script_id}",
     *     summary="Delete a script",
     *     operationId="deleteScript",
     *     tags={"Scripts"},
     *     @OA\Parameter(
     *         description="ID of script to return",
     *         in="path",
     *         name="script_id",
     *         required=true,
     *         @OA\Schema(
     *           type="string",
     *         )
     *     ),
     *     @OA\Response(
     *         response=204,
     *         description="success",
     *     ),
     * )
     */
    public function destroy(Script $script)
    {
        $script->delete();
        ScriptDeleted::dispatch($script);

        return response([], 204);
    }

    public function close(Script $script)
    {
        $script->deleteDraft();

        return response([], 204);
    }

    /**
     * Normalize script input before executing the script.
     * Script data and config must be an object (associative array), the script
     * microservice rejects list payloads like [{}] with a 422.
     */
    private function getRequestArray($value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        $result = [];

        if (is_array($value)) {
            if (!array_is_list($value)) {
                $result = $value;
            } elseif (count($value) === 1 && is_array($value[0])) {
                // Unwrap [{}] or [{"key": "value"}] to object form; ignore other lists.
                $result = $value[0];
            }
        }

        return $result;
    }
}
