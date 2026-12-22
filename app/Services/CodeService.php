<?php

namespace App\Services;

use App\Constants\AuditMenuCode;
use App\Constants\DefaultCodes;
use App\Constants\MemberStatus;
use App\Helpers\ApiResponse;
use App\Helpers\AuditLogHelper;
use App\Helpers\JwtHelper;
use App\Helpers\LogHelper;
use App\Repositories\CodeRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class CodeService
{
    private const FILLABLE = ['code_label', 'description', 'sort_order', 'is_active'];

    protected CodeRepository $codeRepository;
    protected CodeDefaultService $codeDefaultService;

    public function __construct(CodeRepository $codeRepository, CodeDefaultService $codeDefaultService)
    {
        $this->codeRepository     = $codeRepository;
        $this->codeDefaultService = $codeDefaultService;
    }

    public function getCodes(int $authMemberId, array $filters): JsonResponse
    {
        try {
            $churchId = JwtHelper::getChurchIdFromRequest();
            if ($churchId === null) {
                return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
            }

            $this->codeDefaultService->ensure($churchId, $filters['group_key']);
            $list = $this->codeRepository->getCodesByGroup($churchId, $filters['group_key'], $filters);
            return ApiResponse::success(['list' => $list]);
        } catch (\Exception $e) {
            LogHelper::logWrite("[CodeService] getCodes error: " . $e->getMessage(), "code");
            return ApiResponse::fail('INTERNAL_ERROR', '코드 목록 조회 중 오류가 발생했습니다.', 500);
        }
    }

    public function registerCode(int $authMemberId, array $input): JsonResponse
    {
        try {
            $churchId = JwtHelper::getChurchIdFromRequest();
            if ($churchId === null) {
                return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
            }

            $group = $input['group_key'];
            $label = trim($input['code_label']);
            // 교인 상태의 저장값은 이름과 무관하게 둔다 — 이름을 바꿔도 교인 기록이 그대로 이어진다
            $value = $group === DefaultCodes::MEMBER_STATUS
                ? 'custom_' . bin2hex(random_bytes(4))
                : $input['code_value'];

            if (isset(DefaultCodes::PROFILE_COLUMNS[$group])) {
                $value = $label;
                if (mb_strlen($label) > DefaultCodes::PROFILE_VALUE_MAX) {
                    return ApiResponse::fail('VALIDATION_FAILED', '이름은 ' . DefaultCodes::PROFILE_VALUE_MAX . '자까지 입력할 수 있습니다.', 400);
                }
            }

            $this->codeDefaultService->ensure($churchId, $group);

            if ($this->codeRepository->existsCodeValue($churchId, $group, $value)
                || $this->codeRepository->existsCodeLabel($churchId, $group, $label)) {
                return ApiResponse::fail('DUPLICATE_DATA', '이미 등록된 이름입니다. 숨긴 항목이면 다시 켜 주세요.', 400);
            }

            $data = [
                'church_id'   => $churchId,
                'group_key'   => $group,
                'code_value'  => $value,
                'code_label'  => $label,
                'description' => $input['description'] ?? null,
                // 순서를 따로 주지 않으면 맨 뒤
                'sort_order'  => !empty($input['sort_order']) ? (int) $input['sort_order'] : $this->codeRepository->getMaxSortOrder($churchId, $group) + 1,
                'is_active'   => isset($input['is_active']) ? (int) $input['is_active'] : 1,
                'is_system'   => 0,
            ];

            $newId = $this->codeRepository->insertCode($data);

            AuditLogHelper::logCreate(
                memberId:    $authMemberId,
                churchId:    $churchId,
                menuCode:    AuditMenuCode::CODE,
                summary:     "코드 추가: [{$group}] {$label}",
                targetId:    (string) $newId,
                targetLabel: $label,
                created:     $data,
            );

            return ApiResponse::success(['code_id' => $newId]);
        } catch (\Exception $e) {
            LogHelper::logWrite("[CodeService] registerCode error: " . $e->getMessage(), "code");
            return ApiResponse::fail('INTERNAL_ERROR', '코드 등록 중 오류가 발생했습니다.', 500);
        }
    }

    public function updateCode(int $authMemberId, int $codeId, array $input): JsonResponse
    {
        try {
            $churchId = JwtHelper::getChurchIdFromRequest();
            if ($churchId === null) {
                return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
            }

            $code = $this->codeRepository->getCodeById($codeId);
            if ($code === null || (int) $code->church_id !== $churchId) {
                return ApiResponse::fail('NOT_FOUND', '코드를 찾을 수 없습니다.', 404);
            }

            $data = array_intersect_key($input, array_flip(self::FILLABLE));
            if (isset($data['is_active'])) {
                $data['is_active'] = (int) $data['is_active'];
                if ($data['is_active'] === 0 && $code->group_key === DefaultCodes::MEMBER_STATUS && $code->code_value === MemberStatus::ACTIVE) {
                    return ApiResponse::fail('VALIDATION_FAILED', '새 교인의 기본 상태는 숨길 수 없습니다.', 400);
                }
            }

            $column = DefaultCodes::PROFILE_COLUMNS[$code->group_key] ?? null;
            $rename = null;
            if (array_key_exists('code_label', $data)) {
                $label = trim((string) $data['code_label']);
                if ($label === '') {
                    unset($data['code_label']);
                } else {
                    $data['code_label'] = $label;
                    if ($this->codeRepository->existsCodeLabel($churchId, $code->group_key, $label, $codeId)) {
                        return ApiResponse::fail('DUPLICATE_DATA', '이미 등록된 이름입니다.', 400);
                    }
                    // 교인구분·직분은 이름이 그대로 저장되므로 교인 기록도 함께 바꾼다
                    if ($column !== null && $label !== $code->code_value) {
                        if (mb_strlen($label) > DefaultCodes::PROFILE_VALUE_MAX) {
                            return ApiResponse::fail('VALIDATION_FAILED', '이름은 ' . DefaultCodes::PROFILE_VALUE_MAX . '자까지 입력할 수 있습니다.', 400);
                        }
                        if ($this->codeRepository->existsCodeValue($churchId, $code->group_key, $label, $codeId)) {
                            return ApiResponse::fail('DUPLICATE_DATA', '이미 등록된 이름입니다.', 400);
                        }
                        $data['code_value'] = $label;
                        $rename = [$code->code_value, $label];
                    }
                }
            }

            if (!empty($data)) {
                DB::transaction(function () use ($churchId, $codeId, $data, $column, $rename) {
                    $this->codeRepository->updateCode($codeId, $data);
                    if ($rename !== null) {
                        $this->codeRepository->renameProfileValue($churchId, $column, $rename[0], $rename[1]);
                    }
                });
            }

            AuditLogHelper::logUpdate(
                memberId:      $authMemberId,
                churchId:      $churchId,
                menuCode:      AuditMenuCode::CODE,
                summary:       "코드 수정: [{$code->group_key}] {$code->code_label}",
                targetId:      (string) $codeId,
                targetLabel:   $code->code_label,
                before:        (array) $code,
                after:         array_merge((array) $code, $data),
                compareFields: array_keys($data),
            );

            return ApiResponse::success(['code_id' => $codeId]);
        } catch (\Exception $e) {
            LogHelper::logWrite("[CodeService] updateCode error: " . $e->getMessage(), "code");
            return ApiResponse::fail('INTERNAL_ERROR', '코드 수정 중 오류가 발생했습니다.', 500);
        }
    }

    public function deleteCode(int $authMemberId, int $codeId): JsonResponse
    {
        try {
            $churchId = JwtHelper::getChurchIdFromRequest();
            if ($churchId === null) {
                return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
            }

            $code = $this->codeRepository->getCodeById($codeId);
            if ($code === null || (int) $code->church_id !== $churchId) {
                return ApiResponse::fail('NOT_FOUND', '코드를 찾을 수 없습니다.', 404);
            }

            if ((int) $code->is_system === 1) {
                return ApiResponse::fail('INSUFFICIENT_PERMISSION', '기본 항목은 삭제할 수 없습니다. 쓰지 않으려면 숨겨 주세요.', 403);
            }

            // 교인 기록에 쓰이고 있으면 지우지 않고 숨긴다
            $used = $this->codeRepository->countUsage($churchId, $code->group_key, $code->code_value);
            if ($used > 0) {
                $this->codeRepository->updateCode($codeId, ['is_active' => 0]);

                AuditLogHelper::logUpdate(
                    memberId:      $authMemberId,
                    churchId:      $churchId,
                    menuCode:      AuditMenuCode::CODE,
                    summary:       "코드 숨김(사용 중이라 삭제 대신): [{$code->group_key}] {$code->code_label}",
                    targetId:      (string) $codeId,
                    targetLabel:   $code->code_label,
                    before:        (array) $code,
                    after:         array_merge((array) $code, ['is_active' => 0]),
                    compareFields: ['is_active'],
                );

                return ApiResponse::success(['code_id' => $codeId, 'hidden' => true, 'used_count' => $used]);
            }

            $this->codeRepository->deleteCode($codeId);

            AuditLogHelper::logDelete(
                memberId:    $authMemberId,
                churchId:    $churchId,
                menuCode:    AuditMenuCode::CODE,
                summary:     "코드 삭제: [{$code->group_key}] {$code->code_label}",
                targetId:    (string) $codeId,
                targetLabel: $code->code_label,
            );

            return ApiResponse::success(['code_id' => $codeId, 'hidden' => false]);
        } catch (\Exception $e) {
            LogHelper::logWrite("[CodeService] deleteCode error: " . $e->getMessage(), "code");
            return ApiResponse::fail('INTERNAL_ERROR', '코드 삭제 중 오류가 발생했습니다.', 500);
        }
    }
}
