<?php

namespace App\Constants;

/**
 * 교회마다 처음 한 번 등록해 두는 헌금·지출 항목.
 * 지출은 입력 화면이 쓰던 26종 순서 그대로, 예산 대분류는 ExpenseCategoryGroup 을 따른다.
 */
class DefaultFinanceCategories
{
    const OFFERING = 'offering';
    const EXPENSE  = 'expense';
    const KINDS    = [self::OFFERING, self::EXPENSE];

    const NAMES = [
        self::OFFERING => ['주일헌금', '십일조', '감사헌금', '선교헌금', '건축헌금', '지정헌금'],
        self::EXPENSE  => [
            '담임목사 사례비', '목회비', '부교역자 사례비', '외부강사 사례비', '성악금', '세모승격금', '복리후생',
            '퇴직적립', '상회비', '행사비', '예배비', '기관운영(교육부서)', '기관운영(기타)',
            '교육비', '선교', '심방·전도비', '구제·경조사비', '자동차경비', '사무관리비', '교회시설비용',
            '보험료', '대출이자', '차입상환', '자동차부금', '주일식대', '꽃꽂이',
        ],
    ];
}
