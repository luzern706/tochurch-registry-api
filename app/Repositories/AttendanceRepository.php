<?php

namespace App\Repositories;

use Illuminate\Support\Facades\DB;

class AttendanceRepository
{
    /**
     * (member_id, service_id, attend_date) unique key 기준 UPSERT
     *
     * 입력된 row 만 저장 (미체크는 row 없음 = unknown 으로 표시, 되돌리기는 deleteRecords).
     * note 키가 있는 row 만 메모를 덮어쓴다.
     */
    public function upsertAttendances(array $rows): int
    {
        if (empty($rows)) {
            return 0;
        }

        // upsert 는 한 번에 같은 컬럼 구성만 받으므로 note 유무로 나눈다
        $withNote    = array_values(array_filter($rows, fn ($r) => array_key_exists('note', $r)));
        $withoutNote = array_values(array_filter($rows, fn ($r) => !array_key_exists('note', $r)));

        return DB::transaction(function () use ($withNote, $withoutNote) {
            $affected = 0;
            foreach ([[$withNote, ['note']], [$withoutNote, []]] as [$group, $extra]) {
                if (empty($group)) {
                    continue;
                }
                $affected += DB::table('reg_attendance_records')->upsert(
                    $group,
                    ['member_id', 'service_id', 'attend_date'],
                    array_merge(['status', 'recorded_by', 'updated_at'], $extra)
                );
            }

            return $affected;
        });
    }

    /**
     * 지정 교인들의 저장된 출석 기록 (삭제 전 값 보관용)
     */
    public function getRecords(int $churchId, int $serviceId, string $attendDate, array $memberIds): array
    {
        return DB::table('reg_attendance_records')
            ->where('church_id', $churchId)
            ->where('service_id', $serviceId)
            ->where('attend_date', $attendDate)
            ->whereIn('member_id', $memberIds)
            ->get(['member_id', 'status', 'note'])
            ->toArray();
    }

    /**
     * 미체크로 되돌린 교인의 출석 기록 삭제 (메모 포함)
     */
    public function deleteRecords(int $churchId, int $serviceId, string $attendDate, array $memberIds): int
    {
        return DB::table('reg_attendance_records')
            ->where('church_id', $churchId)
            ->where('service_id', $serviceId)
            ->where('attend_date', $attendDate)
            ->whereIn('member_id', $memberIds)
            ->delete();
    }

    /**
     * 특정 예배/날짜의 출석부 (교회 내 활성 교인 전체 LEFT JOIN)
     * 옵션 필터: organization_id (소속 교인만)
     */
    public function getRosterForService(int $churchId, int $serviceId, string $attendDate, ?int $organizationId): array
    {
        // 교인별 소속 조직명 1건 서브쿼리 — 대표 소속, 대표가 없으면 이름순 첫 번째
        $orgSub = DB::table('reg_member_organizations as mo2')
            ->join('reg_organizations as o2', 'o2.id', '=', 'mo2.organization_id')
            ->select('mo2.member_id', DB::raw('COALESCE(MIN(CASE WHEN mo2.is_primary = 1 THEN o2.name END), MIN(o2.name)) as organization_name'))
            ->groupBy('mo2.member_id');

        $query = DB::table('reg_members as m')
            ->leftJoin('reg_attendance_records as ar', function ($join) use ($serviceId, $attendDate) {
                $join->on('ar.member_id', '=', 'm.id')
                     ->where('ar.service_id', '=', $serviceId)
                     ->where('ar.attend_date', '=', $attendDate);
            })
            ->leftJoin('reg_member_profiles as p', 'p.member_id', '=', 'm.id')
            ->leftJoinSub($orgSub, 'org_sub', 'org_sub.member_id', '=', 'm.id')
            ->where('m.church_id', $churchId)
            ->where('m.is_deleted', 0);

        if ($organizationId !== null) {
            $query->join('reg_member_organizations as mo_f', function ($join) use ($organizationId) {
                $join->on('mo_f.member_id', '=', 'm.id')
                     ->where('mo_f.organization_id', '=', $organizationId);
            });
        }

        return $query->orderBy('m.name', 'asc')
            ->get([
                'm.id as member_id', 'm.member_no', 'm.name', 'm.gender', 'm.status as member_status',
                'p.position',
                'org_sub.organization_name',
                'ar.id as attendance_id', 'ar.status as attendance_status',
                'ar.note', 'ar.attend_date', 'ar.recorded_by',
            ])
            ->toArray();
    }

    /**
     * 특정 교인의 기간별 출석 이력
     */
    public function getHistoryByMember(int $memberId, ?string $fromDate, ?string $toDate, ?int $serviceId): array
    {
        $query = DB::table('reg_attendance_records as ar')
            ->join('gh_church_timetable as s', 's.timetable_no', '=', 'ar.service_id')
            ->where('ar.member_id', $memberId);

        if ($fromDate !== null) {
            $query->where('ar.attend_date', '>=', $fromDate);
        }
        if ($toDate !== null) {
            $query->where('ar.attend_date', '<=', $toDate);
        }
        if ($serviceId !== null) {
            $query->where('ar.service_id', $serviceId);
        }

        return $query->orderBy('ar.attend_date', 'desc')
            ->get([
                'ar.id', 'ar.attend_date', 'ar.status', 'ar.note',
                'ar.service_id', 's.name as service_name',
            ])
            ->toArray();
    }
}
