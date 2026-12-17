<?php

namespace App\Repositories;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 교회 페이지 공개·노출 설정(gh_church_page_setting) — 관리 > 교회 페이지 「페이지 공개 설정」.
 *
 * 관리자(02_gh_admin_api)·앱웹(03_gh_www_api)과 공유하는 테이블이며, 교회당 1행이다.
 * 행이 없는 교회는 기본값(전체 공개 · 내부검색/지도 노출 · 외부검색 노출 · 섹션 전체 노출)으로 본다.
 * 스키마: 02_gh_admin_api/docs/30_church_page_setting_small_group.sql
 */
class ChurchPageSettingRepository
{
    public const AUDIENCES = ['public', 'members-only', 'church-only', 'invite-only'];

    public const BOOL_COLUMNS = [
        'page_public', 'search_internal', 'search_map', 'search_external',
        'show_intro', 'show_worship', 'show_news', 'show_media',
    ];

    public static function defaultSetting(): array
    {
        return [
            'page_public' => true,
            'audience' => 'public',
            'search_internal' => true,
            'search_map' => true,
            'search_external' => true,
            'show_intro' => true,
            'show_worship' => true,
            'show_news' => true,
            'show_media' => true,
        ];
    }

    public function tableReady(): bool
    {
        return Schema::hasTable('gh_church_page_setting');
    }

    public function getSetting(int $churchNo): array
    {
        $default = self::defaultSetting();
        if (!$this->tableReady()) {
            return $default;
        }
        $row = DB::table('gh_church_page_setting')->where('church_no', $churchNo)->first();
        if (!$row) {
            return $default;
        }

        $out = ['audience' => in_array($row->audience, self::AUDIENCES, true) ? $row->audience : 'public'];
        foreach (self::BOOL_COLUMNS as $col) {
            $out[$col] = (bool) $row->{$col};
        }

        return $out;
    }

    /** 부분 UPSERT — 넘어온 항목만 바꾸고 나머지는 기존(없으면 기본) 값을 유지한다 */
    public function upsertSetting(int $churchNo, array $changes): void
    {
        $merged = array_merge($this->getSetting($churchNo), $changes);
        $row = ['audience' => $merged['audience']];
        foreach (self::BOOL_COLUMNS as $col) {
            $row[$col] = $merged[$col] ? 1 : 0;
        }
        $row['updated'] = now();

        $query = DB::table('gh_church_page_setting')->where('church_no', $churchNo);
        if ($query->exists()) {
            $query->update($row);
        } else {
            DB::table('gh_church_page_setting')->insert(['church_no' => $churchNo] + $row);
        }
    }
}
