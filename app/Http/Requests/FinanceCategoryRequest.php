<?php

namespace App\Http\Requests;

use App\Constants\DefaultFinanceCategories;
use App\Constants\ExpenseCategoryGroup;
use App\Helpers\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class FinanceCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $kind  = ['required', 'in:' . implode(',', DefaultFinanceCategories::KINDS)];
        $group = 'in:' . implode(',', ExpenseCategoryGroup::ORDER);

        return match ($this->route()?->getActionMethod()) {
            'getOptions', 'getList' => ['kind' => $kind],
            'register'              => [
                'kind'         => $kind,
                'name'         => ['required', 'string', 'max:50'],
                'budget_group' => ['required_if:kind,' . DefaultFinanceCategories::EXPENSE, 'nullable', $group],
            ],
            'update'                => [
                'category_id'  => ['required', 'integer', 'min:1'],
                'name'         => ['nullable', 'string', 'max:50'],
                'budget_group' => ['nullable', $group],
                'is_active'    => ['nullable', 'boolean'],
            ],
            default                 => [],
        };
    }

    public function attributes(): array
    {
        return [
            'kind'         => '구분',
            'category_id'  => '항목 ID',
            'name'         => '항목 이름',
            'budget_group' => '예산 대분류',
        ];
    }

    public function messages(): array
    {
        return [
            'required'    => ':attribute 값을 입력해주세요.',
            'required_if' => ':attribute 값을 선택해주세요.',
            'in'          => ':attribute 값이 허용된 값이 아닙니다.',
            'max'         => ':attribute 은(는) 최대 :max 까지 입력 가능합니다.',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            ApiResponse::fail('VALIDATION_FAILED', $validator->errors()->first(), 400)
        );
    }
}
