<?php

namespace App\Http\Requests;

use App\Helpers\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class PageSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return match ($this->route()?->getActionMethod()) {
            'update' => [
                'page_public'     => ['sometimes', 'boolean'],
                'audience'        => ['sometimes', 'string', 'in:public,members-only,church-only,invite-only'],
                'search_internal' => ['sometimes', 'boolean'],
                'search_map'      => ['sometimes', 'boolean'],
                'search_external' => ['sometimes', 'boolean'],
                'show_intro'      => ['sometimes', 'boolean'],
                'show_worship'    => ['sometimes', 'boolean'],
                'show_news'       => ['sometimes', 'boolean'],
                'show_media'      => ['sometimes', 'boolean'],
            ],
            default => [],
        };
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            ApiResponse::fail('VALIDATION_FAILED', $validator->errors()->first(), 400)
        );
    }
}
