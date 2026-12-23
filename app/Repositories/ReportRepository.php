<?php

namespace App\Repositories;

use App\Constants\MemberStatus;
use Illuminate\Support\Facades\DB;

class ReportRepository
{
    // ─────────────── 교인 통계 ───────────────

    public function countMembers(int $churchId): int
    {
        return DB::table('reg_members')
            ->where('church_id', $churchId)
            ->where('is_deleted', 0)
            ->count();
    }

    public function getMembersByGender(int $churchId): array
    {
        return DB::table('reg_members')
            ->select('gender', DB::raw('COUNT(*) as count'))
            ->where('church_id', $churchId)
            ->where('is_deleted', 0)
            ->groupBy('gender')
            ->get()
            ->toArray();
    }

    public function getMembersByAgeGroup(int $churchId): array
    {
        return DB::table('reg_members')
            ->select(
                DB::raw('FLOOR((YEAR(CURDATE()) - YEAR(birth_date)) / 10) * 10 AS age_group'),
                DB::raw('COUNT(*) as count')
            )
            ->where('church_id', $churchId)
            ->where('is_deleted', 0)
            ->whereNotNull('birth_date')
            ->groupBy('age_group')
            ->orderBy('age_group', 'asc')
            ->get()
            ->toArray();
    }

    public function getMembersByPosition(int $churchId): array
    {
        return DB::table('reg_members as m')
            ->join('reg_member_profiles as p', 'p.member_id', '=', 'm.id')
            ->select('p.position', DB::raw('COUNT(*) as count'))
            ->where('m.church_id', $churchId)
            ->where('m.is_deleted', 0)
            ->groupBy('p.position')
            ->orderBy('count', 'desc')
            ->get()
            ->toArray();
    }

    public function getMembersByAttendanceGrade(int $churchId): array
    {
        return DB::table('reg_members as m')
            ->join('reg_member_profiles as p', 'p.member_id', '=', 'm.id')
            ->select('p.attendance_grade', DB::raw('COUNT(*) as count'))
            ->where('m.church_id', $churchId)
            ->where('m.is_deleted', 0)
            ->groupBy('p.attendance_grade')
            ->get()
            ->toArray();
    }

    public function getMembersByStatus(int $churchId): array
    {
        return DB::table('reg_members')
            ->select('status', DB::raw('COUNT(*) as count'))
            ->where('church_id', $churchId)
            ->where('is_deleted', 0)
            ->groupBy('status')
            ->get()
            ->toArray();
    }

    public function getMembersByMemberType(int $churchId): array
    {
        return DB::table('reg_members as m')
            ->join('reg_member_profiles as p', 'p.member_id', '=', 'm.id')
            ->select('p.member_type', DB::raw('COUNT(*) as count'))
            ->where('m.church_id', $churchId)
            ->where('m.is_deleted', 0)
            ->groupBy('p.member_type')
            ->orderBy('count', 'desc')
            ->get()
            ->toArray();
    }

    /**
     * 새 신자 수 — 시스템 입력일이 아니라 교회 등록일(registered_at) 기준
     */
    public function countRecentMembers(int $churchId, string $sinceDate): int
    {
        return DB::table('reg_members as m')
            ->join('reg_member_profiles as p', 'p.member_id', '=', 'm.id')
            ->where('m.church_id', $churchId)
            ->where('m.is_deleted', 0)
            ->whereBetween('p.registered_at', [$sinceDate, now('Asia/Seoul')->toDateString()])
            ->count();
    }

    public function countActiveVolunteers(int $churchId): int
    {
        return DB::table('reg_service_members as sm')
            ->join('reg_service_teams as t', 't.id', '=', 'sm.service_team_id')
            ->where('t.church_id', $churchId)
            ->where('sm.status', 'active')
            ->distinct()
            ->count('sm.member_id');
    }

    public function countActiveEducationParticipants(int $churchId): int
    {
        return DB::table('reg_education_records as r')
            ->join('reg_education_sessions as s', 's.id', '=', 'r.session_id')
            ->where('s.church_id', $churchId)
            ->where('r.status', 'ongoing')
            ->distinct()
            ->count('r.member_id');
    }

    // ─────────────── 출석 통계 ───────────────

    public function getAttendanceCountByStatus(int $churchId, ?int $serviceId, string $fromDate, string $toDate, ?int $organizationId): array
    {
        $query = DB::table('reg_attendance_records as ar')
            ->select('ar.status', DB::raw('COUNT(*) as count'))
            ->where('ar.church_id', $churchId)
            ->whereBetween('ar.attend_date', [$fromDate, $toDate]);

        if ($serviceId !== null) {
            $query->where('ar.service_id', $serviceId);
        }
        if ($organizationId !== null) {
            $query->join('reg_member_organizations as mo', function ($join) use ($organizationId) {
                $join->on('mo.member_id', '=', 'ar.member_id')
                     ->where('mo.organization_id', '=', $organizationId);
            });
        }

        return $query->groupBy('ar.status')->get()->toArray();
    }

    /** 재적 인원 — 조직을 주면 그 조직들에 속한 재적 교인 (중복 소속은 한 번) */
    public function countEnrolled(int $churchId, ?array $organizationIds = null): int
    {
        $query = DB::table('reg_members as m')
            ->where('m.church_id', $churchId)
            ->where('m.is_deleted', 0)
            ->whereNotIn('m.status', MemberStatus::offRoll());

        if ($organizationIds !== null) {
            $this->whereInOrganizations($query, 'm.id', $organizationIds);
        }

        return $query->count();
    }

    /**
     * 날짜별(또는 주별) 출석 인원 — 재적 교인만, 같은 사람은 한 번만 센다.
     * 그 기간에 한 번이라도 출석이면 출석, 결석 체크만 있으면 결석.
     *
     * @param  'date'|'week'  $bucket  week 는 월요일 날짜로 묶는다
     * @return array<int, object{attend_date:string, present_count:int, absent_count:int, total_count:int}>
     */
    public function getAttendanceByPeriod(int $churchId, ?int $serviceId, string $fromDate, string $toDate, ?array $organizationIds = null, string $bucket = 'date', bool $sundayOnly = false): array
    {
        $period = $bucket === 'week'
            ? 'DATE_SUB(ar.attend_date, INTERVAL WEEKDAY(ar.attend_date) DAY)'
            : 'ar.attend_date';

        $perMember = DB::table('reg_attendance_records as ar')
            ->join('reg_members as m', 'm.id', '=', 'ar.member_id')
            ->where('ar.church_id', $churchId)
            ->where('m.is_deleted', 0)
            ->whereNotIn('m.status', MemberStatus::offRoll())
            ->whereBetween('ar.attend_date', [$fromDate, $toDate])
            ->whereIn('ar.status', ['present', 'absent'])
            ->selectRaw("$period as period, ar.member_id, MAX(ar.status = 'present') as was_present")
            ->groupBy('period', 'ar.member_id');

        if ($serviceId !== null) {
            $perMember->where('ar.service_id', $serviceId);
        }
        if ($sundayOnly) {
            $perMember->whereRaw('DAYOFWEEK(ar.attend_date) = 1');
        }
        if ($organizationIds !== null) {
            $this->whereInOrganizations($perMember, 'ar.member_id', $organizationIds);
        }

        return DB::query()->fromSub($perMember, 't')
            ->selectRaw('period as attend_date, SUM(was_present) as present_count, SUM(1 - was_present) as absent_count, COUNT(*) as total_count')
            ->groupBy('period')
            ->orderBy('period')
            ->get()
            ->map(function ($row) {
                $row->present_count = (int) $row->present_count;
                $row->absent_count  = (int) $row->absent_count;
                $row->total_count   = (int) $row->total_count;
                return $row;
            })
            ->all();
    }

    private function whereInOrganizations($query, string $memberColumn, array $organizationIds): void
    {
        $query->whereExists(function ($q) use ($memberColumn, $organizationIds) {
            $q->from('reg_member_organizations as mo')
              ->whereColumn('mo.member_id', $memberColumn)
              ->whereIn('mo.organization_id', $organizationIds);
        });
    }

    /** 조직 목록 (하위 조직 합산용) */
    public function getOrganizations(int $churchId): array
    {
        return DB::table('reg_organizations')
            ->where('church_id', $churchId)
            ->get(['id', 'name', 'parent_id'])
            ->all();
    }

    public function getActiveServices(int $churchId): array
    {
        return DB::table('gh_church_timetable')
            ->where('church_no', $churchId)
            ->where('is_active', 1)
            ->orderBy('sort_order')
            ->orderBy('timetable_no')
            ->get(['timetable_no as id', 'name', 'category', 'day_of_week', WorshipRepository::recordCountColumn()])
            ->all();
    }

    public function getMemberRateDistribution(int $churchId, string $fromDate, string $toDate): array
    {
        return DB::select("
            SELECT bucket, COUNT(*) AS count
            FROM (
                SELECT
                    m.id,
                    CASE
                        WHEN (present_count + absent_count) = 0 THEN 'no_record'
                        WHEN present_count / (present_count + absent_count) >= 0.9 THEN '90_plus'
                        WHEN present_count / (present_count + absent_count) >= 0.8 THEN '80_89'
                        WHEN present_count / (present_count + absent_count) >= 0.7 THEN '70_79'
                        WHEN present_count / (present_count + absent_count) >= 0.6 THEN '60_69'
                        ELSE 'under_60'
                    END AS bucket
                FROM reg_members AS m
                LEFT JOIN (
                    SELECT member_id,
                        SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) AS present_count,
                        SUM(CASE WHEN status = 'absent'  THEN 1 ELSE 0 END) AS absent_count
                    FROM reg_attendance_records
                    WHERE church_id = ?
                      AND attend_date BETWEEN ? AND ?
                    GROUP BY member_id
                ) AS ar ON ar.member_id = m.id
                WHERE m.church_id = ? AND m.is_deleted = 0
                  AND m.status NOT IN ('" . implode("','", MemberStatus::offRoll()) . "')
            ) AS t
            GROUP BY bucket
        ", [$churchId, $fromDate, $toDate, $churchId]);
    }

    // ─────────────── 헌금 통계 ───────────────

    public function getOfferingTotals(int $churchId, string $fromDate, string $toDate, ?string $category): array
    {
        $query = DB::table('reg_offering_records')
            ->select(
                DB::raw('COUNT(*) as count'),
                DB::raw('COALESCE(SUM(amount), 0) as total_amount')
            )
            ->where('church_id', $churchId)
            ->whereBetween('offer_date', [$fromDate, $toDate]);

        if ($category !== null) {
            $query->where('category', $category);
        }

        $row = $query->first();
        return [
            'count'        => (int) ($row->count ?? 0),
            'total_amount' => (int) ($row->total_amount ?? 0),
        ];
    }

    /** 전체 기간 누적 헌금 합계 (재정 대시보드 "현재 잔액" 근사 계산용) */
    public function getOfferingCumulativeTotal(int $churchId): int
    {
        return (int) DB::table('reg_offering_records')
            ->where('church_id', $churchId)
            ->sum('amount');
    }

    /** 주차별 헌금 추이 (재정 통계 화면용) — fromDate 기준 7일 단위로 구간을 나눔 */
    public function getOfferingWeeklyTrend(int $churchId, string $fromDate, string $toDate): array
    {
        return DB::table('reg_offering_records')
            ->where('church_id', $churchId)
            ->whereBetween('offer_date', [$fromDate, $toDate])
            ->selectRaw('FLOOR(DATEDIFF(offer_date, ?) / 7) as week_idx, SUM(amount) as total_amount', [$fromDate])
            ->groupBy('week_idx')
            ->orderBy('week_idx', 'asc')
            ->get()
            ->map(fn ($r) => ['week_idx' => (int) $r->week_idx, 'total_amount' => (int) $r->total_amount])
            ->toArray();
    }

    public function getOfferingByCategory(int $churchId, string $fromDate, string $toDate): array
    {
        return DB::table('reg_offering_records')
            ->select(
                'category',
                DB::raw('COUNT(*) as count'),
                DB::raw('SUM(amount) as total_amount')
            )
            ->where('church_id', $churchId)
            ->whereBetween('offer_date', [$fromDate, $toDate])
            ->groupBy('category')
            ->orderBy('total_amount', 'desc')
            ->get()
            ->toArray();
    }

    public function getOfferingMonthlyTrend(int $churchId, string $fromDate, string $toDate, ?string $category): array
    {
        $query = DB::table('reg_offering_records')
            ->select(
                DB::raw('DATE_FORMAT(offer_date, "%Y-%m") as ym'),
                DB::raw('COUNT(*) as count'),
                DB::raw('SUM(amount) as total_amount')
            )
            ->where('church_id', $churchId)
            ->whereBetween('offer_date', [$fromDate, $toDate]);

        if ($category !== null) {
            $query->where('category', $category);
        }

        return $query->groupBy('ym')->orderBy('ym', 'asc')->get()->toArray();
    }

    // 월(ym) x 헌금항목(category) 교차표 — 기간별 조회 화면의 피벗 테이블용
    public function getOfferingCategoryMonthlyPivot(int $churchId, string $fromDate, string $toDate): array
    {
        return DB::table('reg_offering_records')
            ->select(
                DB::raw('DATE_FORMAT(offer_date, "%Y-%m") as ym'),
                'category',
                DB::raw('SUM(amount) as total_amount')
            )
            ->where('church_id', $churchId)
            ->whereBetween('offer_date', [$fromDate, $toDate])
            ->groupBy('ym', 'category')
            ->orderBy('ym', 'asc')
            ->get()
            ->toArray();
    }

    // 주(일요일 시작) x 헌금항목 교차표 — 기간별 조회의 주별 보기
    public function getOfferingCategoryWeeklyPivot(int $churchId, string $fromDate, string $toDate): array
    {
        return DB::table('reg_offering_records')
            ->select(
                DB::raw('DATE_FORMAT(DATE_SUB(offer_date, INTERVAL (DAYOFWEEK(offer_date) - 1) DAY), "%Y-%m-%d") as week_start'),
                'category',
                DB::raw('SUM(amount) as total_amount')
            )
            ->where('church_id', $churchId)
            ->whereBetween('offer_date', [$fromDate, $toDate])
            ->groupBy('week_start', 'category')
            ->orderBy('week_start', 'asc')
            ->get()
            ->toArray();
    }

    // ─────────────── 심방 통계 ───────────────

    public function getVisitCount(int $churchId, string $fromDate, string $toDate, ?int $visitorMemberId): int
    {
        $query = DB::table('reg_visit_records')
            ->where('church_id', $churchId)
            ->whereBetween('visit_date', [$fromDate, $toDate]);

        if ($visitorMemberId !== null) {
            $query->where('visitor_member_id', $visitorMemberId);
        }

        return $query->count();
    }

    public function getVisitByVisitor(int $churchId, string $fromDate, string $toDate, int $limit = 10): array
    {
        return DB::table('reg_visit_records as v')
            ->leftJoin('reg_members as m', 'm.id', '=', 'v.visitor_member_id')
            ->select(
                'v.visitor_member_id',
                'm.name as visitor_name',
                DB::raw('COUNT(*) as count')
            )
            ->where('v.church_id', $churchId)
            ->whereBetween('v.visit_date', [$fromDate, $toDate])
            ->groupBy('v.visitor_member_id', 'm.name')
            ->orderBy('count', 'desc')
            ->limit($limit)
            ->get()
            ->toArray();
    }

    public function getVisitByType(int $churchId, string $fromDate, string $toDate): array
    {
        return DB::table('reg_visit_records')
            ->select('visit_type', DB::raw('COUNT(*) as count'))
            ->where('church_id', $churchId)
            ->whereBetween('visit_date', [$fromDate, $toDate])
            ->groupBy('visit_type')
            ->get()
            ->toArray();
    }
}
