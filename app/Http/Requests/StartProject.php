<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StartProject extends FormRequest
{
    public function rules(): array
    {
        return [
            'height' => 'sometimes|integer|in:720,1080', 'duration' => 'required|integer|min:1', 'rights' => 'exclude_if:source,youtube|accepted', 'source' => 'required|in:file,direct,youtube',
            'platforms' => 'required|array|list|min:1|max:4', 'platforms.*' => 'required|integer|distinct|exists:presets,id',
            'shortest' => 'required|integer|min:5', 'longest' => 'required|integer|gte:shortest|max:180',
            'minimum' => 'required|integer|min:1', 'maximum' => 'required|integer|gte:minimum|max:30',
            'intro' => 'required|boolean', 'outro' => 'required|boolean', 'branding' => 'required|integer|between:0,20',
        ];
    }
}
