<?php

namespace App\Services;

use App\Constants\AuditActionType;
use App\Constants\AuditMenuCode;
use App\Helpers\ApiResponse;
use App\Helpers\LogHelper;
use App\Repositories\AdminRepository;
use App\Repositories\AuditLogRepository;
use Illuminate\Http\JsonResponse;

class SystemService
{
    protected AdminRepository $adminRepository;
    protected AuditLogRepository $auditLogRepository;

    protected const ROLE_LABELS = [
        'admin'     => '관리자',
        'pastor'    => '담임',
        'minister'  => '사역자',
        'volunteer' => '봉사자',
    ];

    protected const RECENT_LOGIN_DAYS = 7;
    protected const RECENT_ACTIVITY_LIMIT = 10;

    public function __construct(AdminRepository $adminRepository, AuditLogRepository $auditLogRepository)
    {
        $this->adminRepository    = $adminRepository;
        $this->auditLogRepository = $auditLogRepository;
    }

    public function getOverview(int $churchId): JsonResponse
    {
        try {
            $userStats = $this->adminRepository->getUserStats($churchId);
            $logs      = $this->auditLogRepository->getRecentLogs($churchId, self::RECENT_ACTIVITY_LIMIT);

            $activities = array_map(function ($log) {
                return [
                    'date'         => $log->created_at,
                    'user'         => $this->auditUserName($log),
                    'menu_code'    => $log->menu_code,
                    'menu_label'   => AuditMenuCode::label($log->menu_code),
                    'action_type'  => $log->action_type,
                    'action_label' => AuditActionType::label($log->action_type),
                    'target'       => $log->target_label ?: $log->summary,
                ];
            }, $logs);

            return ApiResponse::success([
                'users' => $userStats,
                'roles' => [
                    'total'  => count(self::ROLE_LABELS),
                    'labels' => array_values(self::ROLE_LABELS),
                ],
                'recent_logins' => [
                    'count' => $this->adminRepository->getRecentLoginCount($churchId, self::RECENT_LOGIN_DAYS),
                    'days'  => self::RECENT_LOGIN_DAYS,
                ],
                'activities' => $activities,
            ]);
        } catch (\Exception $e) {
            LogHelper::logWrite("[SystemService] getOverview error: " . $e->getMessage(), "system");
            return ApiResponse::fail('INTERNAL_ERROR', '현황 조회 중 오류가 발생했습니다.', 500);
        }
    }

    /** 로그의 「사용자」 — 이름이 비어 있으면 아이디 */
    private function auditUserName(object $log): string
    {
        $name = trim((string) $log->admin_name);

        return $name !== '' ? $name : ($log->admin_login_id ?? '(탈퇴한 사용자)');
    }

    /** 재정 수정·삭제의 이전 값을 한 줄로. 그 밖의 로그는 '' */
    private function financeChangeText(object $log): string
    {
        $financeMenus = [AuditMenuCode::OFFERING, AuditMenuCode::EXPENSE, AuditMenuCode::BUDGET, AuditMenuCode::FINANCE_SETTING];
        if (!in_array($log->menu_code, $financeMenus, true)) {
            return '';
        }

        $labels = [
            'amount' => '금액', 'category' => '항목', 'offer_date' => '헌금일', 'expense_date' => '지출일',
            'year' => '연도', 'method' => '방법', 'ledger' => '원장', 'purpose' => '용도', 'vendor' => '거래처',
            'note' => '비고', 'name' => '이름',
        ];
        $detail = json_decode((string) $log->change_detail, true);
        $parts  = [];
        $text   = fn ($key, $value) => $key === 'amount' ? number_format((int) $value) . '원' : (is_scalar($value) ? (string) $value : '-');

        foreach ($detail['changes'] ?? [] as $key => $change) {
            if (isset($labels[$key])) {
                $parts[] = "{$labels[$key]} {$text($key, $change['before'] ?? null)} → {$text($key, $change['after'] ?? null)}";
            }
        }
        foreach ($detail['deleted'] ?? [] as $key => $value) {
            if (isset($labels[$key])) {
                $parts[] = "{$labels[$key]} {$text($key, $value)}";
            }
        }

        return implode(' · ', $parts);
    }

    public function getAuditLogs(array $filters, int $churchId): JsonResponse
    {
        try {
            $page = (int) ($filters['page'] ?? 1);
            $size = (int) ($filters['size'] ?? 20);

            $data = $this->auditLogRepository->getLogList($churchId, $filters, $page, $size);
            $data['list'] = array_map(function ($log) {
                return [
                    'audit_no'     => $log->audit_no,
                    'date'         => $log->created_at,
                    'user'         => $this->auditUserName($log),
                    'menu_code'    => $log->menu_code,
                    'menu_label'   => AuditMenuCode::label($log->menu_code),
                    'action_type'  => $log->action_type,
                    'action_label' => AuditActionType::label($log->action_type),
                    'target'       => $log->target_label ?: $log->summary,
                    'summary'      => $log->summary,
                    'detail'       => $this->financeChangeText($log),
                ];
            }, $data['list']->all());

            return ApiResponse::success($data);
        } catch (\Exception $e) {
            LogHelper::logWrite("[SystemService] getAuditLogs error: " . $e->getMessage(), "system");
            return ApiResponse::fail('INTERNAL_ERROR', '활동 로그 조회 중 오류가 발생했습니다.', 500);
        }
    }
}
