<?php

namespace ProcessMaker\Http\Controllers\Api;

use DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use ProcessMaker\Helpers\SensitiveDataHelper;
use ProcessMaker\Http\Controllers\Controller;
use ProcessMaker\Http\Resources\ApiCollection;
use ProcessMaker\Http\Resources\ApiResource;
use ProcessMaker\Http\Resources\SecurityLogs;
use ProcessMaker\Jobs\DownloadSecurityLog;
use ProcessMaker\Models\Media;
use ProcessMaker\Models\SecurityLog;
use ProcessMaker\Models\User;

class SecurityLogController extends Controller
{
    /**
     * Allowed order_by values and their safe SQL expressions.
     * JSON paths must be hardcoded; never interpolate user input into DB::raw().
     */
    private const ALLOWED_ORDER_BY = [
        'id' => 'id',
        'event' => 'event',
        'ip' => 'ip',
        'user_id' => 'user_id',
        'occurred_at' => 'occurred_at',
        'meta.browser.name' => "meta->>'$.browser.name'",
        'meta.os.name' => "meta->>'$.os.name'",
    ];

    /**
     * Get a list of Security Logs.
     *
     * @param Request $request
     *
     * @return \Illuminate\Http\Response
     *
     * @OA\Get(
     *     path="/security-logs",
     *     summary="Returns all security logs",
     *     operationId="getSecurityLogs",
     *     tags={"Security Logs"},
     *     @OA\Parameter(ref="#/components/parameters/filter"),
     *     @OA\Parameter(ref="#/components/parameters/order_by"),
     *     @OA\Parameter(ref="#/components/parameters/order_direction"),
     *     @OA\Parameter(ref="#/components/parameters/per_page"),
     *
     *     @OA\Response(
     *         response=200,
     *         description="list of security logs",
     *         @OA\JsonContent(
     *             type="object",
     *             @OA\Property(
     *                 property="data",
     *                 type="array",
     *                 @OA\Items(ref="#/components/schemas/securityLog"),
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
        $query = SecurityLog::query();

        if ($filter = $request->input('filter')) {
            $filter = '%' . mb_strtolower($filter) . '%';
            $query->where('event', 'like', $filter)
                  ->orWhere(DB::raw('LOWER(ip)'), 'like', $filter)
                  ->orWhere(DB::raw("LOWER(meta->>'$.browser.name')"), 'like', $filter)
                  ->orWhere(DB::raw("LOWER(meta->>'$.os.name')"), 'like', $filter);
        }

        $this->applyColumnOrdering($query, $request);

        if ($pmql = $request->input('pmql')) {
            $query->pmql($pmql);
        }

        // Get total
        $totalCount = $query->count();

        // Always paginate using query object instead "ApiCollection" class
        $query->paginate($request->input('per_page', 10));

        // Get records
        $response = $query->get();

        return new ApiCollection($response, $totalCount);
    }

    /**
     * Apply ORDER BY using a whitelist so user input never reaches DB::raw().
     */
    private function applyColumnOrdering($query, Request $request): void
    {
        $orderBy = $request->input('order_by');
        if (!$orderBy || !array_key_exists($orderBy, self::ALLOWED_ORDER_BY)) {
            return;
        }

        $orderDirection = strtolower((string) $request->input('order_direction', 'asc'));
        if (!in_array($orderDirection, ['asc', 'desc'], true)) {
            $orderDirection = 'asc';
        }

        $column = self::ALLOWED_ORDER_BY[$orderBy];
        if (str_contains($column, '->>')) {
            $query->orderBy(DB::raw($column), $orderDirection);
        } else {
            $query->orderBy($column, $orderDirection);
        }
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     *
     * @OA\Get(
     *     path="/security-logs/{securityLog}",
     *     summary="Get single security log by ID",
     *     operationId="getSecurityLog",
     *     tags={"Security Logs"},
     *     @OA\Parameter(
     *         description="ID of security log to return",
     *         in="path",
     *         name="securityLog",
     *         required=true,
     *         @OA\Schema(
     *           type="string",
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Successfully found the security log",
     *         @OA\JsonContent(
     *             type="object",
     *             @OA\Property(
     *                 property="data",
     *                 type="array",
     *                 @OA\Items(ref="#/components/schemas/securityLog"),
     *             )
     *         ),
     *     ),
     * )
     */
    public function show(SecurityLog $securityLog)
    {
        return new ApiResource($securityLog);
    }

    public function store(Request $request)
    {
        $request->validate(SecurityLog::rules());

        $securityLog = new SecurityLog();
        $fields = SensitiveDataHelper::parseArray($request->json()->all());
        $securityLog->fill($fields);
        $securityLog->saveOrFail();

        return new SecurityLogs($securityLog->refresh());
    }

    private function download(Request $request, User $user = null)
    {
        if (!Media::s3IsReady()) {
            return response()->json([
                'success' => false,
                'message' => __('You seem to be missing access to this feature. Please contact ProcessMaker Support.'),
            ]);
        }
        $request->validate([
            'format' => 'required|string|in:xml,csv',
        ]);
        $sessionUser = Auth::user();

        // Call the Event
        DownloadSecurityLog::dispatch($sessionUser, $request->input('format'), $user ? $user->id : null)
            ->delay(now()->addSeconds(5));

        return response()->json([
            'success' => true,
            'message' => __('The file is processing. You may continue working while the log file compiles.'),
        ]);
    }

    public function downloadForAllUsers(Request $request)
    {
        return $this->download($request);
    }

    public function downloadForUser(Request $request, User $user)
    {
        return $this->download($request, $user);
    }
}
