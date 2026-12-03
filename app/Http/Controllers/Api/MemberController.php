<?php

namespace App\Http\Controllers\Api;

use App\Constants\AuditMenuCode;
use App\Helpers\ApiResponse;
use App\Helpers\JwtHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\MemberRequest;
use App\Services\MemberService;
use App\Services\PermissionService;
use Illuminate\Http\JsonResponse;

class MemberController extends Controller
{
    protected MemberService $memberService;

    public function __construct(MemberService $memberService)
    {
        $this->memberService = $memberService;
    }

    public function checkDuplicate(MemberRequest $request): JsonResponse
    {
        $authMemberId = JwtHelper::getAdminNoFromRequest($request);
        if ($authMemberId === null) {
            return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
        }

        return $this->memberService->checkDuplicate($authMemberId, $request->validated());
    }

    public function sendInvite(MemberRequest $request): JsonResponse
    {
        $authMemberId = JwtHelper::getAdminNoFromRequest($request);
        if ($authMemberId === null) {
            return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
        }

        return $this->memberService->sendInvite($authMemberId, (int) $request->validated()['member_id']);
    }

    public function uploadProfileImage(MemberRequest $request): JsonResponse
    {
        $authMemberId = JwtHelper::getAdminNoFromRequest($request);
        if ($authMemberId === null) {
            return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
        }
        $churchId = JwtHelper::getChurchIdFromRequest();
        if ($churchId === null) {
            return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
        }

        return $this->memberService->uploadProfileImage($request->validated()['file'], $churchId);
    }

    public function getList(MemberRequest $request): JsonResponse
    {
        $authMemberId = JwtHelper::getAdminNoFromRequest($request);
        if ($authMemberId === null) {
            return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
        }

        return $this->memberService->getMemberList($authMemberId, $request->validated());
    }

    public function getDetail(MemberRequest $request): JsonResponse
    {
        $authMemberId = JwtHelper::getAdminNoFromRequest($request);
        if ($authMemberId === null) {
            return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
        }

        $validated = $request->validated();
        return $this->memberService->getMemberDetail($authMemberId, (int) $validated['member_id']);
    }

    public function register(MemberRequest $request): JsonResponse
    {
        $authMemberId = JwtHelper::getAdminNoFromRequest($request);
        if ($authMemberId === null) {
            return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
        }

        return $this->memberService->registerMember($authMemberId, $request->validated());
    }

    public function update(MemberRequest $request): JsonResponse
    {
        $authMemberId = JwtHelper::getAdminNoFromRequest($request);
        if ($authMemberId === null) {
            return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
        }

        $validated = $request->validated();
        $memberId  = (int) $validated['member_id'];
        unset($validated['member_id']);

        return $this->memberService->updateMember($authMemberId, $memberId, $validated);
    }

    public function delete(MemberRequest $request): JsonResponse
    {
        $authMemberId = JwtHelper::getAdminNoFromRequest($request);
        if ($authMemberId === null) {
            return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
        }

        $validated = $request->validated();
        // 연결 기록까지 지울 때 헌금이 있으면 헌금 권한이 필요하다
        $role = JwtHelper::getAdminRoleFromRequest();
        $canDeleteOffering = $role === 'admin' || app(PermissionService::class)->hasMenuAccess(
            (int) JwtHelper::getChurchIdFromRequest(), $role, AuditMenuCode::OFFERING, $authMemberId
        );

        return $this->memberService->deleteMember($authMemberId, (int) $validated['member_id'], (bool) ($validated['purge_linked'] ?? false), $canDeleteOffering);
    }

    public function getLinkedData(MemberRequest $request): JsonResponse
    {
        $authMemberId = JwtHelper::getAdminNoFromRequest($request);
        if ($authMemberId === null) {
            return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
        }

        return $this->memberService->getLinkedData((int) $request->validated()['member_id']);
    }

    public function getOrganizations(MemberRequest $request): JsonResponse
    {
        $authMemberId = JwtHelper::getAdminNoFromRequest($request);
        if ($authMemberId === null) {
            return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
        }

        return $this->memberService->getMemberOrganizations((int) $request->validated()['member_id']);
    }
}
