<?php

namespace App\Services;

use App\Constants\AuditMenuCode;
use App\Helpers\ApiResponse;
use App\Helpers\AuditLogHelper;
use App\Helpers\JwtHelper;
use App\Helpers\LogHelper;
use App\Repositories\ChurchPageSettingRepository;
use Illuminate\Http\JsonResponse;
use Throwable;

/**
 * 관리 > 교회 페이지 「페이지 공개 설정」 — gh_church_page_setting(관리자·앱웹과 공유) 조회·저장.
 * 외부 검색엔진 노출(search_external)도 여기서 켜고 끈다(두레이 「교회로 파비콘과 검색개발」 12/17 답변).
 */
class PageSettingService
{
    public function __construct(
        protected ChurchPageSettingRepository $repository,
        protected ChurchSlugService $slugService,
    ) {
    }

    public function get(): JsonResponse
    {
        try {
            $churchId = JwtHelper::getChurchIdFromRequest();
            if ($churchId === null) {
                return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
            }

            return ApiResponse::success($this->repository->getSetting($churchId));
        } catch (Throwable $e) {
            LogHelper::logWrite('[PageSettingService] get error: ' . $e->getMessage(), 'pageSetting');

            return ApiResponse::fail('INTERNAL_ERROR', '서버 오류가 발생했습니다.', 500);
        }
    }

    public function update(int $authMemberId, array $input): JsonResponse
    {
        try {
            $churchId = JwtHelper::getChurchIdFromRequest();
            if ($churchId === null) {
                return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
            }
            if (!$this->repository->tableReady()) {
                return ApiResponse::fail('INTERNAL_ERROR', '설정을 저장할 수 없습니다. 잠시 후 다시 시도해 주세요.', 500);
            }

            $changes = array_intersect_key($input, array_flip(array_merge(['audience'], ChurchPageSettingRepository::BOOL_COLUMNS)));
            if (empty($changes)) {
                return ApiResponse::fail('VALIDATION_FAILED', '수정할 항목이 없습니다.', 400);
            }

            $before = $this->repository->getSetting($churchId);
            $this->repository->upsertSetting($churchId, $changes);
            $after = $this->repository->getSetting($churchId);

            // 외부 검색 노출을 켠 인증 교회에 주소가 없으면 이때 발급한다
            if ($after['search_external']) {
                $this->slugService->issueIfEligible($churchId, $authMemberId);
            }

            AuditLogHelper::logUpdate(
                memberId: $authMemberId, churchId: $churchId, menuCode: AuditMenuCode::WEBSITE,
                summary: '페이지 공개 설정 수정', targetId: (string) $churchId, targetLabel: '페이지 공개 설정',
                before: $before, after: $after, compareFields: array_keys($after),
            );

            return ApiResponse::success($after);
        } catch (Throwable $e) {
            LogHelper::logWrite('[PageSettingService] update error: ' . $e->getMessage(), 'pageSetting');

            return ApiResponse::fail('INTERNAL_ERROR', '서버 오류가 발생했습니다.', 500);
        }
    }
}
