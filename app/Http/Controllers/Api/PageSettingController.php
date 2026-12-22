<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ApiResponse;
use App\Helpers\JwtHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\PageSettingRequest;
use App\Services\ChurchSlugService;
use App\Services\PageSettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** 관리 > 교회 페이지 「페이지 공개 설정」 */
class PageSettingController extends Controller
{
    public function __construct(protected PageSettingService $service)
    {
    }

    public function get(PageSettingRequest $request): JsonResponse
    {
        if (JwtHelper::getAdminNoFromRequest($request) === null) {
            return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
        }

        return $this->service->get();
    }

    public function update(PageSettingRequest $request): JsonResponse
    {
        $authMemberId = JwtHelper::getAdminNoFromRequest($request);
        if ($authMemberId === null) {
            return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
        }

        return $this->service->update($authMemberId, $request->validated());
    }

    public function getSlug(Request $request, ChurchSlugService $slugService): JsonResponse
    {
        if (JwtHelper::getAdminNoFromRequest($request) === null) {
            return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
        }

        return $slugService->get();
    }

    public function checkSlug(Request $request, ChurchSlugService $slugService): JsonResponse
    {
        if (JwtHelper::getAdminNoFromRequest($request) === null) {
            return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
        }
        $slug = $request->input('slug');

        return $slugService->check(is_string($slug) ? $slug : '');
    }

    public function updateSlug(Request $request, ChurchSlugService $slugService): JsonResponse
    {
        $authMemberId = JwtHelper::getAdminNoFromRequest($request);
        if ($authMemberId === null) {
            return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
        }
        $slug = $request->input('slug');

        return $slugService->update($authMemberId, is_string($slug) ? $slug : '');
    }
}
