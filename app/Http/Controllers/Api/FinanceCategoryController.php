<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ApiResponse;
use App\Helpers\JwtHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\FinanceCategoryRequest;
use App\Services\FinanceCategoryService;
use Illuminate\Http\JsonResponse;

class FinanceCategoryController extends Controller
{
    protected FinanceCategoryService $categoryService;

    public function __construct(FinanceCategoryService $categoryService)
    {
        $this->categoryService = $categoryService;
    }

    /** 헌금·지출 입력 화면의 선택 목록 */
    public function getOptions(FinanceCategoryRequest $request): JsonResponse
    {
        return $this->categoryService->getList($request->validated()['kind']);
    }

    /** 재정 설정 화면 */
    public function getList(FinanceCategoryRequest $request): JsonResponse
    {
        return $this->categoryService->getList($request->validated()['kind']);
    }

    public function register(FinanceCategoryRequest $request): JsonResponse
    {
        $memberNo = JwtHelper::getAdminNoFromRequest($request);
        if ($memberNo === null) {
            return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
        }

        return $this->categoryService->register($memberNo, $request->validated());
    }

    public function update(FinanceCategoryRequest $request): JsonResponse
    {
        $memberNo = JwtHelper::getAdminNoFromRequest($request);
        if ($memberNo === null) {
            return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
        }

        return $this->categoryService->update($memberNo, $request->validated());
    }
}
