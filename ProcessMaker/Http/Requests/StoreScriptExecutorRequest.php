<?php

namespace ProcessMaker\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use ProcessMaker\Enums\ScriptExecutorType;
use ProcessMaker\Models\Script;

class StoreScriptExecutorRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->is_administrator;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => [
                'required',
                Rule::unique('script_executors', 'title')
                    ->where('language', request('language')),
            ],
            'language' => [
                'required',
                Rule::in($this->getLanguages()),
            ],
            'type' => [
                'sometimes',
                new Enum(ScriptExecutorType::class),
                'nullable',
            ],
            'base_image_version' => [
                'required',
                'string',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'title.unique' => __('The Name for language :language has already been taken.',
                ['language' => config('script-runners')[request('language')]['name'] ?? request('language')]),
            'base_image_version.required' => __('A Base Image is required'),
        ];
    }

    public function getLanguages(): array
    {
        return array_filter(Script::scriptFormatValues(), function ($language) {
            return !in_array($language, Script::deprecatedLanguages);
        });
    }
}
