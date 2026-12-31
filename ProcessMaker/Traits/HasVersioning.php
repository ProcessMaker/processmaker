<?php

namespace ProcessMaker\Traits;

use Facades\ProcessMaker\Helpers\CachedSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;
use ProcessMaker\Facades\WorkflowManager;
use ProcessMaker\Models\Process;
use ProcessMaker\Models\ProcessMakerModel;
use ProcessMaker\Models\ProcessRequest;
use ProcessMaker\Models\ProcessVersion;

trait HasVersioning
{
    /**
     * The "boot" method of HasVersioning.
     */
    public static function bootHasVersioning()
    {
        static::addGlobalScope('published', function (Builder $builder): void {
            $builder->published();
        });

        // Save a version every time the model is saved.
        static::saved([static::class, 'saveNewVersion']);
    }

    /**
     * Get the published for the model.
     */
    public function scopePublished($query)
    {
        $query->whereHas('versions', function ($query): void {
            // Avoid migration errors when 'draft' column does not exist.
            $hasDraftColumn = CachedSchema::hasColumn($query->getModel()->getTable(), 'draft');
            $query->when($hasDraftColumn, function ($query): void {
                $query->where('draft', false);
            });
        });
    }

    /**
     * Save a new version of a model
     */
    public static function saveNewVersion(Model $model)
    {
        $model->saveVersion();
    }

    /**
     * Save a published version of the model.
     */
    public function saveVersion()
    {
        $draft = $this->getDraftVersion();

        if ($draft && !$this->isPublishingVersionableContent()) {
            $this->syncDraftMetadata($draft);

            return null;
        }

        $attributes = $this->getModelAttributes();
        $version = $this->versions()->create($attributes);

        // Delete draft version.
        try {
            $this->deleteDraft($this->alternative ?? null);
        } catch(QueryException $e) {
            // Skip delete if the screen version is used in a process.
        }

        return $version;
    }

    /**
     * Attributes that trigger publishing a new version when changed.
     * Return null to always publish on save (legacy behavior).
     */
    protected function getVersionableAttributes(): ?array
    {
        return null;
    }

    /**
     * Determine if the current save publishes versionable content.
     */
    protected function isPublishingVersionableContent(): bool
    {
        $versionableAttributes = $this->getVersionableAttributes();

        if ($versionableAttributes === null) {
            return true;
        }

        return !empty(array_intersect(
            array_keys($this->getChanges()),
            $versionableAttributes
        ));
    }

    /**
     * Sync metadata from the model to an existing draft without overwriting versionable content.
     */
    private function syncDraftMetadata(Model $draft): void
    {
        $attributes = $this->getModelAttributes();

        foreach ($this->getVersionableAttributes() ?? [] as $attribute) {
            unset($attributes[$attribute]);
        }

        foreach ($attributes as $key => $value) {
            if ($draft->getAttribute($key) != $value) {
                $draft->fill($attributes);
                $draft->save();

                return;
            }
        }
    }

    /**
     * Save a draft version of the model
     *
     * @param string|null $alternative Overwrite the alternative identifier.
     *
     * @return ProcessMakerModel
     */
    public function saveDraft(string $alternative = null)
    {
        $attributes = $this->getModelAttributes();

        $attributes['draft'] = true;
        if ($this->hasAlternative()) {
            $alternative = $alternative ?: $this->alternative;
            $attributes['alternative'] = $alternative;

            $processVersion = ProcessVersion::where('process_id', $this->id)
                ->where('alternative', $attributes['alternative'])
                ->where('draft', 1)
                ->first();
            if ($processVersion) {
                $attributes['stages'] = $processVersion->stages;
            }
        }

        return $this->versions()->updateOrCreate(
            [
                'draft' => true,
                ...(
                    $this->hasAlternative()
                    ? ['alternative' => $alternative]
                    : []
                ),
            ],
            $attributes
        );
    }

    public function deleteDraft(string $alternative = null)
    {
        $this->versions()->draft()
            ->when(
                $this->hasAlternative() && $alternative,
                function ($query) use ($alternative): void {
                    $query->where('alternative', $alternative);
                }
            )->delete();
    }

    private function getModelAttributes(): array
    {
        $attributes = $this->attributesToArray();
        foreach ($this->hidden as $field) {
            $attributes[$field] = $this->$field;
        }
        unset($attributes['id'],
            $attributes['uuid'],
            $attributes['updated_at'],
            $attributes['created_at'],
            $attributes['has_timer_start_events'],
            $attributes['projects']);

        return $attributes;
    }

    /**
     * Get the latest version of the executable artifact (screen, script)
     *
     * @param string $alternative The alternative version identifier. [A|B]
     *
     * @return ProcessMakerModel
     */
    public function getLatestVersion(string $alternative = 'A')
    {
        return $this->versions()
            ->when(
                $this->hasAlternative(),
                function ($query) use ($alternative): void {
                    $query->where('alternative', $alternative);
                }
            )
            ->orderBy('id', 'desc')
            ->published()
            ->first();
    }

    /**
     * Get the latest version of the model (process, screen, script)
     *
     * @return ProcessMakerModel The published version of the artifact
     */
    public function getPublishedVersion(array $data)
    {
        $implementation = WorkflowManager::NAYRA_PUBLISHER . get_class($this);
        $existsCustomPublisher = $implementation
            && WorkflowManager::existsServiceImplementation($implementation);
        if ($existsCustomPublisher) {
            $response = WorkflowManager::runServiceImplementation(
                $implementation,
                $data,
                [
                    'process' => $this,
                ],
            );

            return $response['publishedVersion'];
        }

        return $this->getLatestVersion();
    }

    /**
     * Get the latest version of artifact (screen, script)
     *
     * @param string $alternative The alternative version identifier. [A|B]
     *
     * @return ProcessMakerModel
     */
    public function getDraftOrPublishedLatestVersion(string $alternative = 'A')
    {
        return $this->versions()
            ->when(
                $this->hasAlternative(),
                function ($query) use ($alternative): void {
                    $query->where('alternative', $alternative);
                }
            )
            ->orderBy('id', 'desc')
            ->first();
    }

    /**
     * Get the latest version of artifact (screen, script)
     *
     * @param string $alternative The alternative version identifier. [A|B]
     *
     * @return ProcessMakerModel
     */
    public function getDraftVersion(string $alternative = null)
    {
        $alternative = $alternative ?: ($this->alternative ?? null);

        return $this->versions()
            ->when(
                $this->hasAlternative(),
                function ($query) use ($alternative): void {
                    $query->where('alternative', $alternative);
                }
            )
            ->draft()
            ->first();
    }

    /**
     * Return the version that was active when the task's request was started
     *
     * @param ProcessRequest $processRequest The process request object.
     *
     * @return ProcessMakerModel
     */
    public function versionFor(ProcessRequest $processRequest = null)
    {
        // Skip version locking for now
        // It will be re-added with more configurable options in a future version
        return $processRequest && $processRequest->process && $this instanceof Process
            ? $processRequest->process->getLatestVersion($processRequest->processVersion->alternative)
            : $this->getLatestVersion();
    }

    /**
     * Returns true if the model has alternatives.
     *
     * @return false
     */
    public function hasAlternative()
    {
        return false;
    }
}
