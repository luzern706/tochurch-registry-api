<?php

namespace App\Constants;

/**
 * 데모 체험(보기 전용) 토큰이 부를 수 있는 API 목록.
 *
 * 라우트가 전부 POST 라 방식으로는 조회·저장을 구분할 수 없어 허용 목록으로 판단한다.
 * 여기 없는 요청은 모두 차단되므로, 새 API 는 따로 추가하기 전까지 데모에서 막힌다.
 *
 * 일부러 뺀 조회 API — 데모 교회를 실제로 선택한 사람의 개인정보나 운영 정보가 보일 수 있는 것:
 * 가입 승인 목록, 성도 인증 목록·연락처, 상담 신청, 게시글 신고, 관리자 계정, 활동 로그, 문자 연동 키.
 */
class DemoAccessPolicy
{
    private const ALLOWED = [
        'auth'          => ['signOut'],
        'profile'       => ['getMyProfile'],
        'onboarding'    => ['getStatus'],
        'notice'        => ['getList', 'getDetail', 'getResourceList'],
        'churchProfile' => ['getProfile', 'getPastorOptions', 'getDenominationOptions'],
        'permission'    => ['getMyPermissions', 'getMatrix'],
        'member'        => ['checkDuplicate', 'getList', 'getDetail', 'getLinkedData', 'getOrganizations'],
        'memberCert'    => ['getCounts'],
        'organization'  => ['getSidebarTree', 'getList', 'getDetail', 'getMembersByOrg'],
        'family'        => ['getList'],
        'worship'       => ['getList', 'getDetail'],
        'intro'         => ['getIntro'],
        'pageSetting'   => ['get', 'slug/get'],
        'news'          => ['getList', 'bulletin/getList', 'qna/getList', 'testimony/getList'],
        'media'         => ['sermon/getList', 'churchVideo/getList', 'gallery/getList', 'ministry/getList'],
        'attendance'    => ['getListByService', 'getListByMember'],
        'visit'         => ['getList', 'getDetail', 'getUnvisitedList', 'getAbsenceTargetList'],
        'prayer'        => ['getList', 'getDetail', 'getStats'],
        'volunteer'     => ['getList', 'getDetail', 'getVolunteersByTeam', 'getTeamsByMember', 'getHistory', 'getTeamHistory', 'attendance/getSheet', 'attendance/getMemberStats'],
        'education'     => ['getCourseList', 'getCourseDetail', 'session/getList', 'session/getDetail', 'getEnrollmentsBySession', 'getSessionsByMember', 'attendance/getSheet', 'attendance/getMemberStats'],
        'offering'      => ['getList', 'getDetail', 'getListByMember'],
        'expense'       => ['getList', 'getDetail', 'getCategoryStats', 'getReceiptStats'],
        'budget'        => ['getStatus'],
        'financeReport' => ['getMonthly', 'getAnnual'],
        'financeSetting' => ['getSettings'],
        'financeAccount' => ['getList', 'getActiveList'],
        'financeCategory' => ['getList', 'getOptions'],
        'message'       => ['getList', 'getDetail', 'template/getList', 'template/getActiveList', 'template/getDetail', 'push/getFilterOptions', 'push/getTargetSummary', 'push/getDetail'],
        'code'          => ['getOptions', 'getCodes'],
        'setting'       => ['getSettings'],
        'report'        => ['getMemberStats', 'getAttendanceStats', 'getAttendanceStatsByOrg', 'getStatsByService', 'getMemberRateDistribution', 'getOfferingStats', 'getVisitStats', 'getDashboard', 'getFinanceDashboard', 'getFinanceStats'],
    ];

    /** @param string $path 요청 경로 (예: api/v4/member/getList) */
    public static function allows(string $path): bool
    {
        if (!preg_match('#^(?:api/)?v4/([^/]+)/(.+)$#', trim($path, '/'), $m)) {
            return false;
        }

        return in_array($m[2], self::ALLOWED[$m[1]] ?? [], true);
    }
}
