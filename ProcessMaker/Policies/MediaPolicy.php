<?php

namespace ProcessMaker\Policies;

use Illuminate\Auth\Access\HandlesAuthorization;
use ProcessMaker\Models\Media;
use ProcessMaker\Models\ProcessRequest;
use ProcessMaker\Models\TaskDraft;
use ProcessMaker\Models\User;

class MediaPolicy
{
    use HandlesAuthorization;

    /**
     * Run before all methods to determine if the
     * user is an admin and can do everything.
     *
     * @param  User  $user
     * @return mixed
     */
    public function before(User $user)
    {
        if ($user->is_administrator) {
            return true;
        }
    }

    /**
     * Determine whether the user can view the media.
     *
     * @param  User  $user
     * @param  Media  $media
     * @return mixed
     */
    public function view(User $user, Media $media)
    {
        if ($user->hasPermission('view-files')) {
            return true;
        }

        $subject = $this->authorizationSubject($media);
        if ($subject && $user->can('view', $subject)) {
            return true;
        }

        // Task assignees can download draft uploads even when request view is limited
        return $this->canAccessViaTaskDraft($user, $media, 'view');
    }

    /**
     * Determine whether the user can create media.
     *
     * @param  User  $user
     * @return mixed
     */
    public function create(User $user)
    {
        if ($user->hasPermission('create-files')) {
            return true;
        }

        $model = $this->modelFromCreateRequest();
        if (!$model) {
            return false;
        }

        return $this->canCreateForModel($user, $model);
    }

    /**
     * Determine whether the user can update the media.
     *
     * @param  User  $user
     * @param  Media  $media
     * @return mixed
     */
    public function update(User $user, Media $media)
    {
        if ($user->hasPermission('update-files')) {
            return true;
        }

        $subject = $this->authorizationSubject($media);
        if ($subject && $user->can('update', $subject)) {
            return true;
        }

        return $this->canAccessViaTaskDraft($user, $media, 'update');
    }

    /**
     * Determine whether the user can delete the media.
     *
     * @param  User  $user
     * @param  Media  $media
     * @return mixed
     */
    public function delete(User $user, Media $media)
    {
        if ($user->hasPermission('delete-files')) {
            return true;
        }

        $subject = $this->authorizationSubject($media);
        if ($subject && ($user->can('update', $subject) || $user->can('participate', $subject))) {
            return true;
        }

        return $this->canAccessViaTaskDraft($user, $media, 'update');
    }

    /**
     * Resolve the model used for authorization.
     *
     * Task-draft uploads authorize against the parent process request.
     */
    private function authorizationSubject(Media $media)
    {
        $model = $media->model;
        if (!$model) {
            return null;
        }

        if ($model instanceof TaskDraft) {
            return $this->processRequestForTaskDraft($model, $media);
        }

        return $model;
    }

    private function processRequestForTaskDraft(TaskDraft $draft, ?Media $media = null): ?ProcessRequest
    {
        if ($media) {
            $requestId = $media->getCustomProperty('parent_process_request_id');
            if ($requestId) {
                $request = ProcessRequest::find($requestId);
                if ($request) {
                    return $request;
                }
            }
        }

        return $draft->processRequestToken?->processRequest;
    }

    private function canAccessViaTaskDraft(User $user, Media $media, string $ability): bool
    {
        $model = $media->model;
        if (!$model instanceof TaskDraft) {
            return false;
        }

        $task = $model->processRequestToken;
        if (!$task) {
            return false;
        }

        return (bool) $user->can($ability, $task);
    }

    /**
     * Resolve the attach-to model from the create-media request payload.
     */
    private function modelFromCreateRequest()
    {
        $request = request();
        $class = $request->input('model');
        $modelId = $request->input('model_id');

        if (!$class || !$modelId || !class_exists($class)) {
            return null;
        }

        return (new $class)->find($modelId);
    }

    /**
     * Whether the user may create media for the given model.
     */
    private function canCreateForModel(User $user, $model): bool
    {
        if ($model instanceof TaskDraft && $this->canCreateForTaskDraft($user, $model)) {
            return true;
        }

        return $user->can('create', $model) || $user->can('update', $model);
    }

    /**
     * Task-draft uploads may be created by request participants or the task assignee.
     */
    private function canCreateForTaskDraft(User $user, TaskDraft $model): bool
    {
        $subject = $this->processRequestForTaskDraft($model);
        if ($subject && ($user->can('participate', $subject) || $user->can('update', $subject))) {
            return true;
        }

        $task = $model->processRequestToken;

        return (bool) ($task && $user->can('update', $task));
    }
}
