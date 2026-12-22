<?php

namespace App\Repositories;

use Illuminate\Support\Facades\DB;

/**
 * 교회 주소(gh_church.slug · gh_church_slug_history) — 관리자(02)·앱웹(03)과 공유하는 테이블.
 */
class ChurchSlugRepository
{
    /** 02_gh_admin_api/docs/83 SQL 적용 여부 */
    public function ready(): bool
    {
        static $ready = null;

        return $ready ??= (int) DB::selectOne(
            "SELECT COUNT(*) AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gh_church_slug_history' AND COLUMN_NAME = 'released_at'"
        )->c > 0;
    }

    public function findChurch(int $churchNo): ?object
    {
        return DB::selectOne(
            'SELECT c.church_no, c.name, c.slug, c.status, c.verify_status, c.is_deleted, g.value AS sigungu,
                    COALESCE(s.search_external, 1) AS search_external
               FROM gh_church c
               LEFT JOIN gh_church_location l ON l.church_no = c.church_no
               LEFT JOIN gh_sigungu g ON g.sigungu_no = l.sigungu_no
               LEFT JOIN gh_church_page_setting s ON s.church_no = c.church_no
              WHERE c.church_no = ? LIMIT 1',
            [$churchNo]
        );
    }

    public function lockChurch(int $churchNo): void
    {
        DB::selectOne('SELECT church_no FROM gh_church WHERE church_no = ? FOR UPDATE', [$churchNo]);
    }

    public function updateSlug(int $churchNo, string $slug): void
    {
        DB::update('UPDATE gh_church SET slug = ? WHERE church_no = ?', [$slug, $churchNo]);
    }

    /** 주소가 없을 때만 넣는다 — 반영된 행 수 */
    public function issueSlug(int $churchNo, string $slug): int
    {
        return DB::update("UPDATE gh_church SET slug = ? WHERE church_no = ? AND (slug IS NULL OR slug = '')", [$slug, $churchNo]);
    }

    public function insertHistory(int $churchNo, string $oldSlug, string $newSlug, int $officeAdminNo): void
    {
        DB::insert(
            'INSERT INTO gh_church_slug_history (church_no, old_slug, new_slug, office_admin_no) VALUES (?, ?, ?, ?)',
            [$churchNo, $oldSlug, $newSlug, $officeAdminNo]
        );
    }

    public function hasHistory(int $churchNo): bool
    {
        return DB::selectOne('SELECT 1 FROM gh_church_slug_history WHERE church_no = ? LIMIT 1', [$churchNo]) !== null;
    }

    public function lastOfficeChangeAt(int $churchNo): ?string
    {
        return DB::selectOne(
            'SELECT MAX(changed_at) AS at FROM gh_church_slug_history WHERE church_no = ? AND office_admin_no IS NOT NULL',
            [$churchNo]
        )->at ?? null;
    }

    public function usedByOther(string $slug, int $churchNo): bool
    {
        return DB::selectOne('SELECT 1 FROM gh_church WHERE slug = ? AND church_no <> ? LIMIT 1', [$slug, $churchNo]) !== null;
    }

    /** 다른 교회가 예전에 써서 301 로 남아 있는 주소 */
    public function usedBeforeByOther(string $slug, int $churchNo): bool
    {
        return DB::selectOne(
            'SELECT 1 FROM gh_church_slug_history WHERE old_slug = ? AND church_no <> ? AND released_at IS NULL LIMIT 1',
            [$slug, $churchNo]
        ) !== null;
    }
}
