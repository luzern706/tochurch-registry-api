<?php

namespace App\Http\Middleware;

use App\Constants\DemoAccessPolicy;
use App\Helpers\ApiResponse;
use App\Helpers\JwtHelper;
use App\Repositories\AuthRepository;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class JwtAuthMiddleware
{
    /**
     * JWT 인증 미들웨어
     *
     * Authorization 헤더의 Bearer 토큰을 추출/검증하여 통과시킨다.
     * 실패 시 ApiResponse 표준 포맷으로 401 응답을 반환한다.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = JwtHelper::extractTokenFromRequest($request);

        if (empty($token)) {
            return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
        }

        if (!JwtHelper::validate($token)) {
            return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
        }

        $payload = JwtHelper::getPayloadFromRequest($request);
        if ($payload === null) {
            return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
        }

        // 토큰이 남아 있어도 계정이 비활성화(권한 회수·출석교회 변경)됐으면 바로 차단한다
        $admin = app(AuthRepository::class)->findAdminByAdminNo((int) ($payload->sub ?? 0));
        if ($admin === null || $admin->status !== 'ALIVE') {
            return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
        }

        // 데모 체험 로그인은 보기 전용 — 허용 목록에 없는 요청은 전부 차단
        if (!empty($payload->demo) && !DemoAccessPolicy::allows($request->path())) {
            return ApiResponse::fail('DEMO_READ_ONLY', '데모 체험에서는 저장·변경할 수 없고, 일부 개인정보 화면은 볼 수 없습니다.', 403);
        }

        return $next($request);
    }
}
