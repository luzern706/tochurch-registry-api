<?php

namespace App\Constants;

/**
 * 교회마다 설정에 미리 등록해 두는 교인 기준 값 (reg_codes).
 * 교인 목록 필터에 보이던 값과 같게 둔다 — 프론트 constants/memberCodes.js · memberStatus.js
 */
class DefaultCodes
{
    const MEMBER_TYPE   = 'member_type';
    const POSITION      = 'position';
    const MEMBER_STATUS = 'member_status';

    const VALUES = [
        self::MEMBER_TYPE => ['새가족', '등록교인', '세례교인', '입교인', '학습교인', '유아세례', '기타'],
        self::POSITION    => ['성도', '집사', '서리집사', '안수집사', '권사', '장로', '전도사', '목사'],
    ];

    /** 교인 프로필 컬럼 — 값이 이름 그대로 저장되는 그룹 */
    const PROFILE_COLUMNS = [
        self::MEMBER_TYPE => 'member_type',
        self::POSITION    => 'position',
    ];

    /** reg_member_profiles.member_type · position 컬럼 길이 */
    const PROFILE_VALUE_MAX = 30;

    public static function isManaged(string $group): bool
    {
        return $group === self::MEMBER_STATUS || isset(self::PROFILE_COLUMNS[$group]);
    }
}
