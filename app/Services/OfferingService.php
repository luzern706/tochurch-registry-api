<?php

namespace App\Services;

use App\Constants\AuditMenuCode;
use App\Helpers\ApiResponse;
use App\Helpers\AuditLogHelper;
use App\Helpers\JwtHelper;
use App\Helpers\LogHelper;
use App\Repositories\MemberRepository;
use App\Repositories\OfferingRepository;
use Illuminate\Http\JsonResponse;

class OfferingService
{
    private const FILLABLE = [
        'member_id', 'offer_date', 'category', 'category_id', 'amount',
        'method', 'ledger',
    ];

    protected OfferingRepository $offeringRepository;
    protected MemberRepository $memberRepository;
    protected FinanceCategoryService $categoryService;

    public function __construct(
        OfferingRepository $offeringRepository,
        MemberRepository $memberRepository,
        FinanceCategoryService $categoryService
    ) {
        $this->offeringRepository = $offeringRepository;
        $this->memberRepository   = $memberRepository;
        $this->categoryService    = $categoryService;
    }

    // TODO(권한): 헌금은 민감 정보. 추후 재무팀/담당자 권한 도입 시 조회/수정/삭제 제한 강화.

    public function getOfferingList(int $authMemberId, array $filters): JsonResponse
    {
        try {
            $churchId = JwtHelper::getChurchIdFromRequest();
            if ($churchId === null) {
                return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
            }

            $data = $this->offeringRepository->getOfferingList($churchId, $filters);
            return ApiResponse::success($data);
        } catch (\Exception $e) {
            LogHelper::logWrite("[OfferingService] getOfferingList error: " . $e->getMessage(), "offering");
            return ApiResponse::fail('INTERNAL_ERROR', '헌금 목록 조회 중 오류가 발생했습니다.', 500);
        }
    }

    public function getOfferingDetail(int $authMemberId, int $offeringId): JsonResponse
    {
        try {
            $churchId = JwtHelper::getChurchIdFromRequest();
            if ($churchId === null) {
                return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
            }

            $offering = $this->offeringRepository->getOfferingById($offeringId);
            if ($offering === null || (int) $offering->church_id !== $churchId) {
                return ApiResponse::fail('NOT_FOUND', '헌금 기록을 찾을 수 없습니다.', 404);
            }

            return ApiResponse::success(['offering' => $offering]);
        } catch (\Exception $e) {
            LogHelper::logWrite("[OfferingService] getOfferingDetail error: " . $e->getMessage(), "offering");
            return ApiResponse::fail('INTERNAL_ERROR', '헌금 상세 조회 중 오류가 발생했습니다.', 500);
        }
    }

    public function registerOffering(int $authMemberId, array $input): JsonResponse
    {
        try {
            $churchId = JwtHelper::getChurchIdFromRequest();
            if ($churchId === null) {
                return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
            }

            if (!empty($input['member_id'])) {
                $member = $this->memberRepository->getMemberById((int) $input['member_id']);
                if ($member === null || (int) $member->church_id !== $churchId) {
                    return ApiResponse::fail('NOT_FOUND', '교인 정보를 찾을 수 없습니다.', 404);
                }
            }

            $data = array_intersect_key($input, array_flip(self::FILLABLE));
            $category = $this->categoryService->resolve($churchId, 'offering', isset($input['category_id']) ? (int) $input['category_id'] : null, $input['category'] ?? null);
            if ($category === null) {
                return ApiResponse::fail('VALIDATION_FAILED', '재정 설정에 등록된 항목을 선택해 주세요.', 400);
            }
            $data = array_merge($data, $category);
            $data['church_id']   = $churchId;
            $data['recorded_by'] = $authMemberId;

            $newId = $this->offeringRepository->insertOffering($data);

            AuditLogHelper::logCreate(
                memberId:    $authMemberId,
                churchId:    $churchId,
                menuCode:    AuditMenuCode::OFFERING,
                summary:     "헌금 등록: {$data['category']} {$data['amount']}원" . (isset($data['member_id']) ? " (member#{$data['member_id']})" : ' (익명)'),
                targetId:    (string) $newId,
                targetLabel: $data['category'],
                created:     ['category' => $data['category'], 'amount' => $data['amount'], 'method' => $data['method'] ?? null, 'member_id' => $data['member_id'] ?? null],
            );

            return ApiResponse::success(['offering_id' => $newId]);
        } catch (\Exception $e) {
            LogHelper::logWrite("[OfferingService] registerOffering error: " . $e->getMessage(), "offering");
            return ApiResponse::fail('INTERNAL_ERROR', '헌금 등록 중 오류가 발생했습니다.', 500);
        }
    }

    public function updateOffering(int $authMemberId, int $offeringId, array $input): JsonResponse
    {
        try {
            $churchId = JwtHelper::getChurchIdFromRequest();
            if ($churchId === null) {
                return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
            }

            $offering = $this->offeringRepository->getOfferingById($offeringId);
            if ($offering === null || (int) $offering->church_id !== $churchId) {
                return ApiResponse::fail('NOT_FOUND', '헌금 기록을 찾을 수 없습니다.', 404);
            }

            if (array_key_exists('member_id', $input) && $input['member_id'] !== null) {
                $member = $this->memberRepository->getMemberById((int) $input['member_id']);
                if ($member === null || (int) $member->church_id !== $churchId) {
                    return ApiResponse::fail('NOT_FOUND', '교인 정보를 찾을 수 없습니다.', 404);
                }
            }

            $data = array_intersect_key($input, array_flip(self::FILLABLE));

            if (isset($data['category_id']) || isset($data['category'])) {
                $category = $this->categoryService->resolve($churchId, 'offering', isset($data['category_id']) ? (int) $data['category_id'] : null, $data['category'] ?? null, $offering->category_id !== null ? (int) $offering->category_id : null);
                if ($category === null) {
                    return ApiResponse::fail('VALIDATION_FAILED', '재정 설정에 등록된 항목을 선택해 주세요.', 400);
                }
                $data = array_merge($data, $category);
            }
            if (!empty($data)) {
                $this->offeringRepository->updateOffering($offeringId, $data);
            }

            $beforeArr = (array) $offering;
            $afterArr  = array_merge($beforeArr, $data);
            AuditLogHelper::logUpdate(
                memberId:      $authMemberId,
                churchId:      $churchId,
                menuCode:      AuditMenuCode::OFFERING,
                summary:       "헌금 수정: offering#{$offeringId} ({$offering->category})",
                targetId:      (string) $offeringId,
                targetLabel:   $offering->category,
                before:        $beforeArr,
                after:         $afterArr,
                compareFields: array_keys($data),
            );

            return ApiResponse::success(['offering_id' => $offeringId]);
        } catch (\Exception $e) {
            LogHelper::logWrite("[OfferingService] updateOffering error: " . $e->getMessage(), "offering");
            return ApiResponse::fail('INTERNAL_ERROR', '헌금 수정 중 오류가 발생했습니다.', 500);
        }
    }

    public function deleteOffering(int $authMemberId, int $offeringId, string $reason): JsonResponse
    {
        try {
            $churchId = JwtHelper::getChurchIdFromRequest();
            if ($churchId === null) {
                return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
            }

            $offering = $this->offeringRepository->getOfferingById($offeringId);
            if ($offering === null || (int) $offering->church_id !== $churchId) {
                return ApiResponse::fail('NOT_FOUND', '헌금 기록을 찾을 수 없습니다.', 404);
            }

            $this->offeringRepository->deleteOffering($offeringId);

            // 기록은 지워지므로 삭제 전 값 전체와 사유를 감사 로그에 남긴다
            $donor  = $offering->member_name ?? '무명';
            $ledger = $offering->ledger ?: '원장 없음';
            AuditLogHelper::logDelete(
                memberId:    $authMemberId,
                churchId:    $churchId,
                menuCode:    AuditMenuCode::OFFERING,
                summary:     mb_substr("헌금 삭제: {$offering->offer_date} {$offering->category} " . number_format((int) $offering->amount) . "원 ({$donor}, {$ledger}) 사유: {$reason}", 0, 500),
                targetId:    (string) $offeringId,
                targetLabel: $offering->category,
                deleted:     [
                    'offer_date'  => $offering->offer_date,
                    'category'    => $offering->category,
                    'amount'      => (int) $offering->amount,
                    'member_id'   => $offering->member_id,
                    'member_name' => $offering->member_name,
                    'method'      => $offering->method,
                    'ledger'      => $offering->ledger,
                    'recorded_by' => $offering->recorded_by,
                    'created_at'  => $offering->created_at,
                    'reason'      => $reason,
                ],
            );

            return ApiResponse::success(['offering_id' => $offeringId]);
        } catch (\Exception $e) {
            LogHelper::logWrite("[OfferingService] deleteOffering error: " . $e->getMessage(), "offering");
            return ApiResponse::fail('INTERNAL_ERROR', '헌금 삭제 중 오류가 발생했습니다.', 500);
        }
    }

    public function getListByMember(int $authMemberId, int $memberId, array $filters): JsonResponse
    {
        try {
            $churchId = JwtHelper::getChurchIdFromRequest();
            if ($churchId === null) {
                return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
            }

            $member = $this->memberRepository->getMemberById($memberId);
            if ($member === null || (int) $member->church_id !== $churchId) {
                return ApiResponse::fail('NOT_FOUND', '교인 정보를 찾을 수 없습니다.', 404);
            }

            $data = $this->offeringRepository->getOfferingsByMember($memberId, $filters);
            $data['member_id'] = $memberId;
            return ApiResponse::success($data);
        } catch (\Exception $e) {
            LogHelper::logWrite("[OfferingService] getListByMember error: " . $e->getMessage(), "offering");
            return ApiResponse::fail('INTERNAL_ERROR', '교인 헌금 이력 조회 중 오류가 발생했습니다.', 500);
        }
    }
}
