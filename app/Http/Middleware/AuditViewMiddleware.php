<?php

namespace App\Http\Middleware;

use App\Helpers\AuditLogHelper;
use App\Helpers\JwtHelper;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * 재정 화면 열람 기록. 라우트에 audit.view:MENU_CODE,화면 이름 으로 붙인다.
 * 응답이 성공한 경우에만 남기며, 기록 실패는 응답에 영향을 주지 않는다.
 */
class AuditViewMiddleware
{
    public function handle(Request $request, Closure $next, string $menuCode, string $label): Response
    {
        $response = $next($request);

        $adminNo  = JwtHelper::getAdminNoFromRequest($request);
        $churchId = JwtHelper::getChurchIdFromRequest();
        if ($response->isSuccessful() && $adminNo !== null && $churchId !== null) {
            [$targetId, $targetLabel] = $this->target($request, $churchId);
            AuditLogHelper::logView($adminNo, $churchId, $menuCode, $label, $targetId, $targetLabel);
        }

        return $response;
    }

    /** 특정 교인·기록을 연 경우 대상 표시 */
    private function target(Request $request, int $churchId): array
    {
        $memberId = (int) $request->input('member_id', 0);
        if ($memberId > 0) {
            try {
                $name = DB::table('reg_members')->where('id', $memberId)->where('church_id', $churchId)->value('name');
            } catch (\Throwable) {
                $name = null;
            }

            return [(string) $memberId, $name];
        }

        $recordId = $request->input('offering_id') ?? $request->input('expense_id');

        return [$recordId !== null ? (string) $recordId : null, null];
    }
}
