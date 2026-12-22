<?php

namespace App\Services;

use App\Constants\AuditMenuCode;
use App\Helpers\ApiResponse;
use App\Helpers\AuditLogHelper;
use App\Helpers\ChurchSlug;
use App\Helpers\JwtHelper;
use App\Helpers\LogHelper;
use App\Repositories\ChurchSlugRepository;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * 관리 > 교회 페이지 「교회 주소」(tochurch.org/{주소}) — 조회·중복확인·변경.
 *
 * 인증 완료 교회만 바꿀 수 있고, 바꾸면 예전 주소는 새 주소로 301 이동하며 다른 교회가 쓸 수 없다.
 * 자동 발급 규칙(issueIfEligible)은 02_gh_admin_api 의 ChurchSlugIssueService 와 같다 — 같이 고쳐야 한다.
 * 스키마: 02_gh_admin_api/docs/64_church_slug.sql, 83_church_slug_korean.sql
 */
class ChurchSlugService
{
    private const DEMO_MARK = '(데모)';

    private const LOG = 'pageSetting';

    public function __construct(protected ChurchSlugRepository $repository)
    {
    }

    public function get(): JsonResponse
    {
        try {
            $churchId = JwtHelper::getChurchIdFromRequest();
            if ($churchId === null) {
                return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
            }
            if (!$this->repository->ready() || !($church = $this->repository->findChurch($churchId))) {
                return ApiResponse::success(['ready' => false, 'slug' => null, 'can_change' => false, 'notice' => '']);
            }

            return ApiResponse::success($this->info($church));
        } catch (Throwable $e) {
            LogHelper::logWrite('[ChurchSlugService] get error: ' . $e->getMessage(), self::LOG);

            return ApiResponse::fail('INTERNAL_ERROR', '서버 오류가 발생했습니다.', 500);
        }
    }

    public function check(string $input): JsonResponse
    {
        try {
            $churchId = JwtHelper::getChurchIdFromRequest();
            if ($churchId === null) {
                return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
            }
            if (!$this->repository->ready()) {
                return ApiResponse::fail('INTERNAL_ERROR', '주소 기능이 아직 준비되지 않았습니다.', 500);
            }

            $slug = ChurchSlug::normalize($input);
            $reason = $this->unavailableReason($slug, $churchId);

            return ApiResponse::success([
                'slug' => $slug,
                'available' => $reason === null,
                'reason' => $reason ?? 'OK',
                'message' => $reason === null ? '사용할 수 있는 주소입니다.' : ChurchSlug::message($reason),
            ]);
        } catch (Throwable $e) {
            LogHelper::logWrite('[ChurchSlugService] check error: ' . $e->getMessage(), self::LOG);

            return ApiResponse::fail('INTERNAL_ERROR', '서버 오류가 발생했습니다.', 500);
        }
    }

    public function update(int $authMemberId, string $input): JsonResponse
    {
        try {
            $churchId = JwtHelper::getChurchIdFromRequest();
            if ($churchId === null) {
                return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
            }
            if (!$this->repository->ready()) {
                return ApiResponse::fail('INTERNAL_ERROR', '주소 기능이 아직 준비되지 않았습니다.', 500);
            }

            $slug = ChurchSlug::normalize($input);

            $result = DB::transaction(function () use ($churchId, $slug, $authMemberId) {
                $this->repository->lockChurch($churchId);
                $church = $this->repository->findChurch($churchId);
                if (!$church || !$this->info($church)['can_change']) {
                    return ['code' => 'NOT_ALLOWED', 'message' => $church ? $this->info($church)['notice'] : '교회를 찾을 수 없습니다.'];
                }

                $old = $church->slug ?: null;
                if ($old === $slug) {
                    return ['code' => 'NO_CHANGES'];
                }
                $reason = $this->unavailableReason($slug, $churchId);
                if ($reason !== null) {
                    return ['code' => $reason];
                }

                $this->repository->updateSlug($churchId, $slug);
                if ($old !== null) {
                    $this->repository->insertHistory($churchId, $old, $slug, $authMemberId);
                }

                return ['code' => 'OK', 'old' => $old, 'church' => $church];
            });

            switch ($result['code']) {
                case 'OK':
                    break;
                case 'NO_CHANGES':
                    return ApiResponse::fail('NO_CHANGES', '지금 쓰는 주소와 같습니다.', 400);
                case 'NOT_ALLOWED':
                    return ApiResponse::fail('NOT_ALLOWED', $result['message'], 403);
                default:
                    $status = in_array($result['code'], ['DUPLICATE', 'USED_BEFORE'], true) ? 409 : 400;

                    return ApiResponse::fail($result['code'], ChurchSlug::message($result['code']), $status);
            }

            AuditLogHelper::logUpdate(
                memberId: $authMemberId, churchId: $churchId, menuCode: AuditMenuCode::WEBSITE,
                summary: '교회 주소 변경', targetId: (string) $churchId, targetLabel: '교회 주소',
                before: ['slug' => $result['old']], after: ['slug' => $slug], compareFields: ['slug'],
            );

            return ApiResponse::success($this->info($this->repository->findChurch($churchId)));
        } catch (QueryException $e) {
            // unique 인덱스 경합(동시 저장)
            if (($e->errorInfo[1] ?? 0) === 1062) {
                return ApiResponse::fail('DUPLICATE', ChurchSlug::message('DUPLICATE'), 409);
            }
            LogHelper::logWrite('[ChurchSlugService] update error: ' . $e->getMessage(), self::LOG);

            return ApiResponse::fail('INTERNAL_ERROR', '서버 오류가 발생했습니다.', 500);
        } catch (Throwable $e) {
            LogHelper::logWrite('[ChurchSlugService] update error: ' . $e->getMessage(), self::LOG);

            return ApiResponse::fail('INTERNAL_ERROR', '서버 오류가 발생했습니다.', 500);
        }
    }

    /** 외부 검색 노출을 켠 인증 교회에 주소가 없으면 발급한다. 설정 저장을 막지 않도록 오류는 기록만 한다. */
    public function issueIfEligible(int $churchNo, int $authMemberId): ?string
    {
        try {
            if (!$this->repository->ready()) {
                return null;
            }
            $church = $this->repository->findChurch($churchNo);
            if (!$church || !$this->eligible($church) || $church->slug || !$church->search_external) {
                return null;
            }
            if ($this->repository->hasHistory($churchNo)) {
                return null;
            }

            foreach (ChurchSlug::candidates($church->name, $church->sigungu) as $slug) {
                $reason = $this->unavailableReason($slug, $churchNo);
                if ($reason === 'BLOCKED') {
                    return null;
                }
                if ($reason !== null) {
                    continue;
                }
                try {
                    if ($this->repository->issueSlug($churchNo, $slug) === 0) {
                        return null;
                    }
                    AuditLogHelper::logUpdate(
                        memberId: $authMemberId, churchId: $churchNo, menuCode: AuditMenuCode::WEBSITE,
                        summary: "교회 주소 자동 발급: {$slug}", targetId: (string) $churchNo, targetLabel: '교회 주소',
                        before: ['slug' => null], after: ['slug' => $slug], compareFields: ['slug'],
                    );

                    return $slug;
                } catch (QueryException $e) {
                    if (($e->errorInfo[1] ?? 0) !== 1062) {
                        throw $e;
                    }
                }
            }
        } catch (Throwable $e) {
            LogHelper::logWrite("[ChurchSlugService] issue failed church_no={$churchNo}: " . $e->getMessage(), self::LOG);
        }

        return null;
    }

    private function eligible(object $church): bool
    {
        return $church->status === 'ALIVE' && $church->verify_status === 'verified'
            && (int) $church->is_deleted === 0 && !str_contains((string) $church->name, self::DEMO_MARK);
    }

    /** 화면에 내려주는 상태 */
    private function info(object $church): array
    {
        $slug = $church->slug ?: null;
        $notice = '';
        $canChange = true;
        $next = null;

        if (!$this->eligible($church)) {
            $canChange = false;
            $notice = '교회 인증이 완료되면 주소를 사용할 수 있습니다.';
        } elseif ($slug === null && !$church->search_external) {
            $canChange = false;
            $notice = '「외부 검색엔진 노출」을 켜고 저장하면 주소가 발급됩니다.';
        } else {
            $last = $this->repository->lastOfficeChangeAt((int) $church->church_no);
            if ($last) {
                $until = Carbon::parse($last)->addDays(ChurchSlug::CHANGE_INTERVAL_DAYS);
                if ($until->isFuture()) {
                    $canChange = false;
                    $next = $until->format('Y-m-d');
                    $notice = ChurchSlug::message('TOO_SOON') . " 다음 변경 가능일: {$next}";
                }
            }
        }

        return [
            'ready' => true,
            'slug' => $slug,
            'can_change' => $canChange,
            'notice' => $notice,
            'next_change_at' => $next,
        ];
    }

    /** 사용 불가 사유 — null=사용 가능 */
    private function unavailableReason(string $slug, int $churchNo): ?string
    {
        $invalid = ChurchSlug::validate($slug);
        if ($invalid !== null) {
            return $invalid;
        }
        if ($this->repository->usedByOther($slug, $churchNo)) {
            return 'DUPLICATE';
        }
        if ($this->repository->usedBeforeByOther($slug, $churchNo)) {
            return 'USED_BEFORE';
        }

        return null;
    }
}
