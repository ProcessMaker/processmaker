<?php

namespace ProcessMaker\Filters;

use Illuminate\Database\Eloquent\Builder;

class TaskSavedSearchFilter extends Filter
{
    public const REQUEST_ATTRIBUTE = 'task_saved_search_column_filters';

    public static function hasSelfServiceSelection(array|string $filters): bool
    {
        if (is_string($filters)) {
            $filters = json_decode($filters, true);
        }

        if (!is_array($filters)) {
            return false;
        }

        foreach ($filters as $filter) {
            if (self::isSelfServiceSelection(
                $filter['subject']['type'] ?? null,
                $filter['operator'] ?? null,
                $filter['value'] ?? null
            ) || self::hasSelfServiceSelection((array) ($filter['or'] ?? []))) {
                return true;
            }
        }

        return false;
    }

    public function addToQuery(Builder $query): void
    {
        if ($this->selectsSelfService()) {
            // Keep multi-value status alternatives inside the surrounding filters.
            $query->where(fn (Builder $statuses) => parent::addToQuery($statuses));

            return;
        }

        parent::addToQuery($query);
    }

    protected function valueAliasMethod()
    {
        return $this->selectsSelfService() ? 'valueAliasTaskSavedSearchStatus' : parent::valueAliasMethod();
    }

    private function selectsSelfService(): bool
    {
        return self::isSelfServiceSelection($this->subjectType, $this->operator, $this->value);
    }

    private static function isSelfServiceSelection($subjectType, $operator, $value): bool
    {
        if ($subjectType !== self::TYPE_STATUS || !in_array($operator, ['=', 'in'], true)) {
            return false;
        }

        foreach ((array) $value as $status) {
            if (is_string($status) && strcasecmp($status, 'Self Service') === 0) {
                return true;
            }
        }

        return false;
    }
}
