<?php

namespace ProcessMaker\Traits;

use Auth;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use ProcessMaker\Filters\Filter;
use ProcessMaker\Managers\DataManager;
use ProcessMaker\Models\Process;
use ProcessMaker\Models\ProcessRequest;
use ProcessMaker\Models\ProcessRequestToken;
use ProcessMaker\Models\User;
use ProcessMaker\Package\SavedSearch\Models\SavedSearch;
use ProcessMaker\Query\SyntaxError;
use ProcessMaker\Services\SmartExtractConfiguration;
use ProcessMaker\Support\TaskDraftIncludes;

trait TaskControllerIndexMethods
{
    private const SELF_SERVICE_STATUS = 'self service';

    private const INDEX_JSON_COLUMNS = ['data', 'self_service_groups', 'token_properties'];

    private const INDEX_COLUMN_FIELD_MAP = [
        'case_number' => ['process_request_id'],
        'case_title' => ['process_request_id'],
        'is_priority' => ['is_priority'],
        'element_name' => ['element_name', 'element_type'],
        'status' => ['status', 'is_self_service', 'due_at'],
        'due_at' => ['due_at'],
        'completed_at' => ['completed_at'],
        'process' => ['process_id'],
        'assignee' => ['user_id', 'is_self_service'],
        'request' => ['process_request_id', 'process_id'],
    ];

    /**
     * Relation columns (e.g. "process_request.name") are not columns of process_request_tokens.
     * They are rendered from eager-loaded relations, so only their foreign key must be selected.
     */
    private const INDEX_RELATION_PREFIX_FIELD_MAP = [
        'process_request.' => ['process_request_id'],
        'processRequest.' => ['process_request_id'],
        'process.' => ['process_id'],
        'user.' => ['user_id'],
    ];

    /** @var list<string>|null */
    private static ?array $indexTokenColumns = null;

    private function indexBaseQuery($request)
    {
        $includes = $this->parseIndexIncludeList($request);
        $includeData = in_array('data', $includes, true);

        $query = ProcessRequestToken::exclude(['data']);

        $query = $query->with([
            'processRequest' => function ($q) use ($includeData) {
                if (!$includeData) {
                    return $q->exclude(['data']);
                }
            },
            // review if bpmn is required here process
            'process' => fn ($q) => $q->exclude(['svg', 'warnings']),
            // review if bpmn is required here processRequest.process
            'processRequest.process' => fn ($q) => $q->exclude(['svg', 'warnings']),
            // The following lines use to much memory but reduce the number of queries
            // bpmn is required here in processRequest.processVersion
            // 'processRequest.processVersion' => fn($q) => $q->exclude(['svg', 'warnings']),
            // review if bpmn is required here processRequest.processVersion.process
            // 'processRequest.processVersion.process' => fn($q) => $q->exclude(['svg', 'warnings']),
            'user',
        ]);

        if (TaskDraftIncludes::includesRootDraft($includes)) {
            $query->with(['draft' => TaskDraftIncludes::rootDraftEagerLoad($includes)]);
        }

        $nestedDraftWith = TaskDraftIncludes::nestedDraftEagerLoadMap($includes);
        if ($nestedDraftWith !== []) {
            $query->with($nestedDraftWith);
        }

        $additionalIncludes = array_values(array_filter(
            $includes,
            fn (string $token) => $token !== 'data' && !TaskDraftIncludes::isDraftToken($token)
        ));

        if ($additionalIncludes !== []) {
            $query->with($additionalIncludes);
        }

        return $query;
    }

    private function indexOptimizedBaseQuery($request)
    {
        $includes = $this->parseIndexIncludeList($request);
        $includeData = in_array('data', $includes, true);

        $query = ProcessRequestToken::query();
        $with = $this->buildOptimizedIndexWith($includes, $includeData);

        $handledIncludes = ['data', 'processRequest', 'process', 'user', 'draft', 'processRequest.process'];
        $additionalIncludes = array_values(array_filter(
            $includes,
            fn (string $token) => !in_array($token, $handledIncludes, true)
                && !TaskDraftIncludes::isDraftToken($token)
        ));

        if (!empty($with)) {
            $query->with($with);
        }

        if (!empty($additionalIncludes)) {
            $query->with($additionalIncludes);
        }

        return $query;
    }

    private function parseIndexIncludeList($request): array
    {
        if (!$request->has('include')) {
            return [];
        }

        return TaskDraftIncludes::parseIncludeList((string) $request->input('include'));
    }

    /**
     * @return array<string, mixed>
     */
    private function buildOptimizedIndexWith(array $includes, bool $includeData): array
    {
        $with = [];

        $needsProcessRequest = in_array('processRequest', $includes, true)
            || in_array('processRequest.process', $includes, true);
        if ($needsProcessRequest) {
            $with['processRequest'] = $this->optimizedProcessRequestEagerLoad($includeData);
        }

        if (in_array('user', $includes, true)) {
            $with['user'] = fn ($q) => $q->select(['id', 'firstname', 'lastname', 'avatar', 'status']);
        }

        if (TaskDraftIncludes::includesRootDraft($includes)) {
            $with['draft'] = TaskDraftIncludes::rootDraftEagerLoad($includes);
        }

        if (in_array('process', $includes, true)) {
            $with['process'] = fn ($q) => $q->select(['id', 'name', 'uuid']);
        }

        if (in_array('processRequest.process', $includes, true)) {
            $with['processRequest.process'] = fn ($q) => $q->select(['id', 'name', 'uuid']);
        }

        $nestedDraftWith = TaskDraftIncludes::nestedDraftEagerLoadMap($includes);
        if (array_key_exists('processRequest.tokens', $nestedDraftWith) && !isset($with['processRequest'])) {
            $with['processRequest'] = $this->optimizedProcessRequestEagerLoad($includeData);
        }
        if (array_key_exists('process.requests.tokens', $nestedDraftWith) && !isset($with['process'])) {
            $with['process'] = fn ($q) => $q->select(['id', 'name', 'uuid']);
        }
        $with = array_merge($with, $nestedDraftWith);

        return $with;
    }

    /**
     * @return list<string>
     */
    private function optimizedProcessRequestSelectColumns(): array
    {
        return [
            'id',
            'uuid',
            'case_number',
            'case_title',
            'name',
            'status',
            'user_id',
            'process_id',
            'parent_id',
        ];
    }

    private function optimizedProcessRequestEagerLoad(bool $includeData): \Closure
    {
        $processRequestColumns = $this->optimizedProcessRequestSelectColumns();

        return function ($q) use ($includeData, $processRequestColumns) {
            $q->select($processRequestColumns);
            if (!$includeData) {
                $q->exclude(['data']);
            }
        };
    }

    private function resolveIndexFields($request): ?array
    {
        $fields = $request->input('fields', '');
        if ($fields) {
            $selectedFields = $this->withIncludeForeignKeys(
                $this->sanitizeIndexFields(array_filter(array_map('trim', explode(',', $fields)))),
                $request
            );
        } else {
            $columns = $request->input('columns', '');
            if (!$columns) {
                return null;
            }
            $selectedFields = $this->mapColumnsToFields(array_map('trim', explode(',', $columns)));
        }

        if (!in_array('id', $selectedFields, true)) {
            $selectedFields[] = 'id';
        }

        return array_values(array_unique($selectedFields));
    }

    /**
     * Eager-loaded relations are matched through foreign keys, so the keys of every
     * requested relation must stay in the projection even if their columns were sanitized away.
     *
     * @param array<int, string> $fields
     * @return list<string>
     */
    private function withIncludeForeignKeys(array $fields, $request): array
    {
        foreach ($this->parseIndexIncludeList($request) as $include) {
            $relation = explode('.', $include)[0];
            foreach (self::INDEX_RELATION_PREFIX_FIELD_MAP as $prefix => $foreignKeys) {
                if ($relation . '.' === $prefix) {
                    $fields = array_merge($fields, $foreignKeys);
                }
            }
        }

        return array_values(array_unique($fields));
    }

    private function mapColumnsToFields(array $columns): array
    {
        $fields = [];

        foreach ($columns as $column) {
            if (str_starts_with($column, 'data.')) {
                continue;
            }

            if (isset(self::INDEX_COLUMN_FIELD_MAP[$column])) {
                $fields = array_merge($fields, self::INDEX_COLUMN_FIELD_MAP[$column]);
                continue;
            }

            if (in_array($column, ['draft', 'actions'], true)) {
                continue;
            }

            $fields = array_merge($fields, $this->sanitizeIndexFields([$column]));
        }

        return array_values(array_unique(array_merge(
            $fields,
            ['id', 'process_id', 'process_request_id']
        )));
    }

    /**
     * Keep only fields that can be safely selected from process_request_tokens.
     * Relation columns are replaced by their foreign key; unknown columns are dropped.
     *
     * @param array<int, string> $fields
     * @return list<string>
     */
    private function sanitizeIndexFields(array $fields): array
    {
        $sanitized = [];

        foreach ($fields as $field) {
            foreach (self::INDEX_RELATION_PREFIX_FIELD_MAP as $prefix => $foreignKeys) {
                if (str_starts_with($field, $prefix)) {
                    $sanitized = array_merge($sanitized, $foreignKeys);
                    continue 2;
                }
            }

            if ($this->isIndexTokenColumn($field)) {
                $sanitized[] = $field;
            }
        }

        return array_values(array_unique($sanitized));
    }

    private function isIndexTokenColumn(string $field): bool
    {
        if (self::$indexTokenColumns === null) {
            self::$indexTokenColumns = (new ProcessRequestToken())->getTableColumns();
        }

        return in_array($field, self::$indexTokenColumns, true);
    }

    private function applyIndexFieldSelection($query, $request): void
    {
        $selectedFields = $this->resolveIndexFields($request);

        if ($selectedFields !== null) {
            $query->select($selectedFields);

            return;
        }

        $query->exclude(self::INDEX_JSON_COLUMNS);
    }

    private function applyFilters($query, $request)
    {
        $filter = $request->input('filter', '');
        if (!empty($filter)) {
            $query->filter($filter);
        }

        $filterByFields = [
            'process_request_tokens.process_id' => 'process_id',
            'process_request_tokens.user_id' => 'user_id',
            'process_request_tokens.status' => 'status',
            'element_id',
            'element_name',
            'process_request_id',
        ];

        $parameters = $request->all();

        foreach ($parameters as $column => $fieldFilter) {
            if (in_array($column, $filterByFields)) {
                if ($column === 'user_id') {
                    $this->applyUserIdFilter($query, $column, $filterByFields, $fieldFilter);
                } elseif ($column === 'process_request_id') {
                    $this->applyProcessRequestIdFilter($query, $column, $filterByFields, $fieldFilter, $parameters);
                } else {
                    $this->applyDefaultFiltering($query, $column, $filterByFields, $fieldFilter);
                }
            }
        }
    }

    private function applyUserIdFilter($query, $column, $filterByFields, $fieldFilter)
    {
        $key = array_search($column, $filterByFields);
        $query->where(function ($query) use ($key, $column, $fieldFilter) {
            $userColumn = is_string($key) ? $key : $column;
            $query->where($userColumn, $fieldFilter);
            $query->orWhere(function ($query) use ($userColumn, $fieldFilter) {
                $query->whereNull($userColumn);
                $query->where('process_request_tokens.is_self_service', 1);
                $user = User::find($fieldFilter);
                $query->where(function ($query) use ($user) {
                    foreach ($user->groups as $group) {
                        $query->orWhereJsonContains(
                            'process_request_tokens.self_service_groups', strval($group->getKey())
                        ); // backwards compatibility
                        $query->orWhereJsonContains(
                            'process_request_tokens.self_service_groups->groups', strval($group->getKey())
                        );
                    }
                    $query->orWhereJsonContains(
                        'process_request_tokens.self_service_groups->users', strval($user->getKey())
                    );
                });
            });
        });
    }

    private function applyProcessRequestIdFilter($query, $column, $filterByFields, $fieldFilter, $parameters)
    {
        $key = array_search($column, $filterByFields);
        $requestIdColumn = is_string($key) ? $key : $column;
        if (empty($parameters['include_sub_tasks'])) {
            $query->where($requestIdColumn, $fieldFilter);
        } else {
            // Include tasks from sub processes
            $ids = ProcessRequest::find($fieldFilter)->childRequests()->pluck('id')->toArray();
            $ids = Arr::prepend($ids, $fieldFilter);
            $query->whereIn($requestIdColumn, $ids);
        }
    }

    private function applyDefaultFiltering($query, $column, $filterByFields, $fieldFilter)
    {
        $key = array_search($column, $filterByFields);
        if (str_contains($fieldFilter, ',')) {
            $query->whereIn(is_string($key) ? $key : $column, explode(',', $fieldFilter));
        } else {
            $operator = is_numeric($fieldFilter) ? '=' : 'like';
            $query->where(is_string($key) ? $key : $column, $operator, $fieldFilter);
        }
    }

    private function addTaskData($response)
    {
        $dataManager = new DataManager();
        $response->getCollection()->transform(function ($row) use ($dataManager) {
            $row->taskData = $dataManager->getData($row, true);

            return $row;
        });

        return $response;
    }

    private function excludeNonVisibleTasks($query, $request, $resolveManagedProcessVisibility = false)
    {
        $nonSystem = filter_var($request->input('non_system'), FILTER_VALIDATE_BOOLEAN);
        $optimized = filter_var($request->input('optimized'), FILTER_VALIDATE_BOOLEAN);
        $allTasks = filter_var($request->input('all_tasks'), FILTER_VALIDATE_BOOLEAN);
        $hitlEnabled = app(SmartExtractConfiguration::class)->hitlEnabled();
        $resolveManagedProcessVisibility = $resolveManagedProcessVisibility && $nonSystem && !$hitlEnabled;
        $includeScreen = filter_var($request->input('includeScreen'), FILTER_VALIDATE_BOOLEAN);
        $query->when(!$allTasks, function ($query) use ($includeScreen) {
            $query->where(function ($query) use ($includeScreen) {
                if ($includeScreen) {
                    $query->orWhere('element_type', '=', 'task');
                    $query->orWhere('element_type', '=', 'startEvent');
                } else {
                    $query->where('element_type', '=', 'task');
                }
                $query->orWhere(function ($query) {
                    $query->where('element_type', '=', 'serviceTask');
                    $query->where('element_name', '=', 'AI Assistant');
                });
            });
        })
            ->when($nonSystem && !$resolveManagedProcessVisibility, function ($query) use ($hitlEnabled, $optimized) {
                if (!$hitlEnabled) {
                    $query->nonSystem($optimized);

                    return;
                }

                $query->where(function ($query) use ($optimized) {
                    $query->nonSystem($optimized);
                    $query->orWhere(function ($query) {
                        $query->where('element_type', '=', 'task');
                        $query->where('element_name', '=', 'Manual Document Review');
                    });
                });
            });

        return $resolveManagedProcessVisibility;
    }

    private function applyColumnOrdering($query, $request)
    {
        $orderColumns = array_map(
            'trim',
            explode(',', (string) $request->input('order_by', 'updated_at'))
        );
        $orderDirections = array_map(
            'trim',
            explode(',', (string) $request->input('order_direction', 'asc'))
        );

        $processRequestColumns = [
            'id',
            'uuid',
            'process_id',
            'process_collaboration_id',
            'user_id',
            'parent_request_id',
            'participant_id',
            'callable_id',
            'status',
            'name',
            'case_number',
            'case_title',
            'case_title_formatted',
            'process_version_id',
            'collaboration_uuid',
            'completed_at',
            'initiated_at',
            'created_at',
            'updated_at',
            'last_stage_id',
            'last_stage_name',
            'progress',
            'execution_revision',
        ];
        $tokenColumns = [
            'id',
            'element_id',
            'element_name',
            'element_type',
            'status',
            'due_at',
            'completed_at',
            'initiated_at',
            'riskchanges_at',
            'user_id',
            'process_id',
            'process_request_id',
            'created_at',
            'updated_at',
            'is_priority',
        ];

        $hasValidOrdering = false;
        foreach ($orderColumns as $index => $column) {
            $direction = strtolower($orderDirections[$index] ?? $orderDirections[0] ?? 'asc');
            $direction = in_array($direction, ['asc', 'desc'], true) ? $direction : 'asc';
            $normalizedColumn = preg_replace(
                '/^(process_request|processRequests)\./',
                'process_requests.',
                $column
            );

            if ($column === 'user.name') {
                $query->orderBy(
                    $this->relatedOrderSubquery('users', 'firstname', 'users.id', 'process_request_tokens.user_id'),
                    $direction
                )->orderBy(
                    $this->relatedOrderSubquery('users', 'lastname', 'users.id', 'process_request_tokens.user_id'),
                    $direction
                );
                $hasValidOrdering = true;
            } elseif (preg_match('/^data\.([A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*)$/', $column, $matches)) {
                $jsonColumn = 'data->' . str_replace('.', '->', $matches[1]);
                $query->orderBy(
                    $this->relatedOrderSubquery(
                        'process_requests',
                        $jsonColumn,
                        'process_requests.id',
                        'process_request_tokens.process_request_id'
                    ),
                    $direction
                );
                $hasValidOrdering = true;
            } elseif (in_array($normalizedColumn, array_map(
                fn ($name) => 'process_requests.' . $name,
                $processRequestColumns
            ), true)) {
                $columnName = substr($normalizedColumn, strlen('process_requests.'));
                if ($columnName === 'id') {
                    $query->orderBy('process_request_tokens.process_request_id', $direction);
                } else {
                    $query->orderBy(
                        $this->relatedOrderSubquery(
                            'process_requests',
                            $columnName,
                            'process_requests.id',
                            'process_request_tokens.process_request_id'
                        ),
                        $direction
                    );
                }
                $hasValidOrdering = true;
            } elseif (in_array($column, $tokenColumns, true)) {
                $query->orderBy('process_request_tokens.' . $column, $direction);
                $hasValidOrdering = true;
            }
        }

        if (!$hasValidOrdering) {
            $query->orderBy('process_request_tokens.updated_at', 'asc');
        }
    }

    private function relatedOrderSubquery(string $table, string $column, string $localKey, string $foreignKey)
    {
        return DB::table($table)
            ->select($column)
            ->whereColumn($localKey, $foreignKey)
            ->limit(1);
    }

    private function applyStatusFilter($query, $request)
    {
        $statusFilter = $request->input('statusfilter', '');
        if ($statusFilter) {
            $statusFilter = array_map(function ($value) {
                return mb_strtoupper(trim($value));
            }, explode(',', $statusFilter));
            $query->whereIn('process_request_tokens.status', $statusFilter);
        }
    }

    private function requestHasStatusFilter($request): bool
    {
        if ($request->filled('status') || $request->filled('statusfilter')) {
            return true;
        }

        if ($this->advancedFilterHasStatus($request)) {
            return true;
        }

        return preg_match('/(?:^|[\s(])status\s*(?:=|!=|<>)/i', $request->input('pmql', '')) === 1;
    }

    private function applyPmql($query, $request, $user)
    {
        $pmql = $request->input('pmql', '');
        if (!empty($pmql)) {
            if ($this->advancedFilterHasStatus($request)) {
                $pmql = $this->removeStatusFromPmql($pmql);

                // Exclusive Self Service: unassigned tasks cannot match a global user_id AND.
                // Mixed Self Service + other statuses: also drop the global user_id AND here;
                // applyMixedSelfServiceStatusFilter() re-applies it only on the regular-status branch.
                if ($this->advancedFilterHasSelfServiceStatus($request)) {
                    $pmql = $this->removeUserIdFromPmql($pmql);
                }
            }

            if (empty($pmql)) {
                return;
            }

            try {
                $query->pmql($pmql, null, $user);
            } catch (QueryException $e) {
                abort('Your PMQL search could not be completed.', 400);
            } catch (SyntaxError $e) {
                abort('Your PMQL contains invalid syntax.', 400);
            }
        }
    }

    private function advancedFilterHasStatus($request): bool
    {
        return !empty($this->getAdvancedFilterArray($request));
    }

    private function advancedFilterHasSelfServiceStatus($request): bool
    {
        return $this->filterDefinitionsContainSelfService($this->getAdvancedFilterArray($request));
    }

    /**
     * True when every Status criterion is Self Service (no In Progress / Completed / etc.).
     */
    private function advancedFilterIsExclusiveSelfService($request): bool
    {
        $statusFilters = array_values($this->getAdvancedFilterArray($request));
        if ($statusFilters === [] || !$this->filterDefinitionsContainSelfService($statusFilters)) {
            return false;
        }

        foreach ($statusFilters as $filter) {
            if ($this->stripSelfServiceFromStatusFilter($filter) !== null) {
                return false;
            }
        }

        return true;
    }

    /**
     * Detect "Self Service" in Status filters, including nested `or` chains produced by the
     * column filter UI (Status = X OR Status = Self Service).
     */
    private function filterDefinitionsContainSelfService(array $filters): bool
    {
        foreach ($filters as $filter) {
            $values = (array) ($filter['value'] ?? []);
            foreach ($values as $value) {
                if (is_string($value) && mb_strtolower($value) === self::SELF_SERVICE_STATUS) {
                    return true;
                }
            }

            $nestedOr = $filter['or'] ?? [];
            if (is_array($nestedOr) && $nestedOr !== [] && $this->filterDefinitionsContainSelfService($nestedOr)) {
                return true;
            }
        }

        return false;
    }

    private function getAdvancedFilterArray($request): array
    {
        $advancedFilter = $request->input('advanced_filter', '');
        if (empty($advancedFilter)) {
            return [];
        }

        $filterArray = is_string($advancedFilter) ? json_decode($advancedFilter, true) : $advancedFilter;
        if (!is_array($filterArray)) {
            return [];
        }

        return array_filter($filterArray, function ($filter) {
            return isset($filter['subject']['type']) && $filter['subject']['type'] === 'Status';
        });
    }

    /**
     * Remove Self Service values from a Status filter (including nested `or`), keeping other statuses.
     * Returns null when nothing remains after stripping Self Service.
     */
    private function stripSelfServiceFromStatusFilter(array $filter): ?array
    {
        $values = is_array($filter['value'] ?? null) ? $filter['value'] : [$filter['value'] ?? null];
        $values = array_values(array_filter($values, function ($value) {
            return $value !== null && $value !== ''
                && (!is_string($value) || mb_strtolower($value) !== self::SELF_SERVICE_STATUS);
        }));

        $nestedOr = [];
        foreach ($filter['or'] ?? [] as $orFilter) {
            if (!is_array($orFilter)) {
                continue;
            }
            $stripped = $this->stripSelfServiceFromStatusFilter($orFilter);
            if ($stripped !== null) {
                $nestedOr[] = $stripped;
            }
        }

        if ($values === [] && $nestedOr === []) {
            return null;
        }

        if ($values === [] && $nestedOr !== []) {
            $first = array_shift($nestedOr);
            if ($nestedOr !== []) {
                $first['or'] = array_values(array_merge($first['or'] ?? [], $nestedOr));
            }

            return $first;
        }

        $filter['value'] = count($values) === 1 ? $values[0] : $values;
        if ($nestedOr === []) {
            unset($filter['or']);
        } else {
            $filter['or'] = $nestedOr;
        }

        return $filter;
    }

    private function removeStatusFromPmql(string $pmql): string
    {
        $pmql = preg_replace('/\s+AND\s+\(status\s*=\s*"[^"]*"\)/i', '', $pmql);
        $pmql = preg_replace('/\(status\s*=\s*"[^"]*"\)\s+AND\s+/i', '', $pmql);
        $pmql = preg_replace('/\(status\s*=\s*"[^"]*"\)/i', '', $pmql);

        return trim($pmql);
    }

    private function removeUserIdFromPmql(string $pmql): string
    {
        $pmql = preg_replace('/\s+AND\s+\(user_id\s*=\s*\d+\)/i', '', $pmql);
        $pmql = preg_replace('/\(user_id\s*=\s*\d+\)\s+AND\s+/i', '', $pmql);
        $pmql = preg_replace('/\(user_id\s*=\s*\d+\)/i', '', $pmql);

        return trim($pmql);
    }

    private function applyAdvancedFilter($query, $request)
    {
        if ($advancedFilter = $request->input('advanced_filter', '')) {
            // Parse the advanced filter
            $filterArray = is_string($advancedFilter) ? json_decode($advancedFilter, true) : $advancedFilter;

            // Check if processesIManage is active and we have processManagerIds
            $processManagerIds = $query->getQuery()->processManagerIds ?? null;
            $isProcessManager = !empty($processManagerIds) && $request->input('processesIManage') === 'true';

            // If processesIManage is active, handle "Self Service" status filter specially
            if ($isProcessManager && is_array($filterArray)) {
                $hasSelfServiceFilter = false;
                $nonStatusFilters = [];
                $statusFilters = [];

                foreach ($filterArray as $filter) {
                    $isStatusFilter = isset($filter['subject']['type']) && $filter['subject']['type'] === 'Status';
                    if (!$isStatusFilter) {
                        $nonStatusFilters[] = $filter;
                        continue;
                    }

                    if ($this->filterDefinitionsContainSelfService([$filter])) {
                        $hasSelfServiceFilter = true;
                        $filter = $this->stripSelfServiceFromStatusFilter($filter);
                        if ($filter === null) {
                            continue;
                        }
                    }

                    $statusFilters[] = $filter;
                }

                if (!$hasSelfServiceFilter) {
                    Filter::filter($query, $filterArray);

                    return;
                }

                if (!empty($nonStatusFilters)) {
                    Filter::filter($query, $nonStatusFilters);
                }

                // Manually apply the Self Service filter for process managers
                $selfServiceTasks = function ($query) use ($processManagerIds) {
                    $query->whereIn('process_request_tokens.process_id', $processManagerIds)
                        ->where('process_request_tokens.is_self_service', 1)
                        ->whereNull('process_request_tokens.user_id')
                        ->where('process_request_tokens.status', 'ACTIVE');
                };

                if (!empty($statusFilters)) {
                    $query->where(function ($query) use ($statusFilters, $selfServiceTasks) {
                        Filter::filter($query, $statusFilters);
                        $query->orWhere($selfServiceTasks);
                    });
                } else {
                    $query->where($selfServiceTasks);
                }
            } elseif (
                is_array($filterArray)
                && $this->filterDefinitionsContainSelfService(array_values($this->getAdvancedFilterArray($request)))
                && !$this->advancedFilterIsExclusiveSelfService($request)
            ) {
                $this->applyMixedSelfServiceStatusFilter($query, $filterArray, $request);
            } else {
                // Normal behavior - apply the filter as-is
                Filter::filter($query, $advancedFilter);
            }
        }
    }

    /**
     * Mixed Status filter (e.g. In Progress OR Self Service):
     * (assignee AND regular statuses) OR eligible Self Service tasks.
     */
    private function applyMixedSelfServiceStatusFilter($query, array $filterArray, $request): void
    {
        $nonStatusFilters = [];
        $regularStatusFilters = [];

        foreach ($filterArray as $filter) {
            $isStatusFilter = isset($filter['subject']['type']) && $filter['subject']['type'] === 'Status';
            if (!$isStatusFilter) {
                $nonStatusFilters[] = $filter;
                continue;
            }

            $stripped = $this->stripSelfServiceFromStatusFilter($filter);
            if ($stripped !== null) {
                $regularStatusFilters[] = $stripped;
            }
        }

        if ($nonStatusFilters !== []) {
            Filter::filter($query, $nonStatusFilters);
        }

        $requestedUserId = $this->parseUserIdFromPmql((string) $request->input('pmql', ''));
        $user = $request->user() ?? Auth::user();

        $query->where(function ($query) use ($regularStatusFilters, $requestedUserId, $user) {
            $query->where(function ($regularQuery) use ($regularStatusFilters, $requestedUserId) {
                if ($regularStatusFilters !== []) {
                    Filter::filter($regularQuery, $regularStatusFilters);
                }
                if ($requestedUserId) {
                    $regularQuery->where('process_request_tokens.user_id', $requestedUserId);
                }
            });

            if ($user) {
                $query->orWhereIn('process_request_tokens.id', $user->availableSelfServiceTasksQuery());
            }
        });
    }

    private function parseUserIdFromPmql(string $pmql): ?int
    {
        if ($pmql === '') {
            return null;
        }

        if (preg_match('/user_id\s*=\s*(\d+)/i', $pmql, $matches)) {
            return (int) $matches[1];
        }

        return null;
    }

    private function applyUserFilter($response, $request, $user)
    {
        // Only filter results if the user id was specified
        if ($request->input('user_id') === $user->id) {
            $response = $response->filter(function ($processRequestToken) use ($request, $user) {
                if ($request->input('status') === 'CLOSED') {
                    return $user->can('view', $processRequestToken->processRequest);
                }

                return $user->can('view', $processRequestToken);
            })->values();
        }

        return $response;
    }

    private function applyForCurrentUser($query, $user)
    {
        if ($user->is_administrator) {
            return $query;
        }

        if ($user->can('view-all_requests')) {
            return $query;
        }

        $query->where(function ($query) use ($user) {
            $query->where('process_request_tokens.user_id', $user->id)
                ->orWhereIn('process_request_tokens.id', $user->availableSelfServiceTasksQuery());
        });
    }

    public function applyProcessManager($query, $user, $request, $resolveManagedProcessVisibility = false)
    {
        $ids = Process::select(['id'])
            ->where(function ($subQuery) use ($user) {
                // Handle both single ID and array of IDs in JSON
                $subQuery->whereRaw("JSON_EXTRACT(properties, '$.manager_id') = ?", [$user->id])
                    ->orWhereRaw("JSON_CONTAINS(JSON_EXTRACT(properties, '$.manager_id'), CAST(? AS JSON))", [$user->id]);
            })
            ->where('status', 'ACTIVE')
            ->when($resolveManagedProcessVisibility, function ($query) {
                // Match token nonSystem(): at least one category must be non-system.
                $query->whereHas('categories', function ($query) {
                    $query->where('is_system', false);
                });
            })
            ->pluck('id')
            ->toArray();

        if (empty($ids)) {
            // If user is not a manager of any process, return no results
            $query->whereRaw('1 = 0');

            return;
        }

        // Show tasks from processes the user manages. Default to ACTIVE unless the request
        // already has an explicit status filter that will be applied later.
        // OR show self-service tasks from those processes
        // Store the process IDs in the query so we can use them later to add self-service tasks
        // We'll add self-service tasks after PMQL is applied to avoid the is_self_service = 0 filter
        $query->getQuery()->processManagerIds = $ids;

        // Apply condition for regular tasks from managed processes
        // Self-service tasks will be added after PMQL to avoid conflicts
        $query->where(function ($query) use ($ids, $request) {
            $query->whereIn('process_request_tokens.process_id', $ids);

            if (!$this->requestHasStatusFilter($request)) {
                $query->where('process_request_tokens.status', 'ACTIVE');
            }
        });
    }

    private function enableUserManager($user)
    {
        // enable user in cache
        Cache::put("user_{$user->id}_manager", true);
    }

    /**
     * Get the ID of the default saved search for tasks
     *
     * @return int|null
     */
    private function getDefaultSavedSearchId()
    {
        $id = null;
        if (class_exists(SavedSearch::class)) {
            $savedSearch = SavedSearch::firstSystemSearchFor(
                Auth::user(),
                SavedSearch::KEY_TASKS,
            );
            if ($savedSearch) {
                $id = $savedSearch->id;
            }
        }

        return $id;
    }
}
