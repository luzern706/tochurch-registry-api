<?php

namespace App\Repositories;

use App\Constants\DefaultCodes;
use Illuminate\Support\Facades\DB;

class CodeRepository
{
    public function getCodesByGroup(int $churchId, string $groupKey, array $filters = []): array
    {
        $query = DB::table('reg_codes')
            ->where('church_id', $churchId)
            ->where('group_key', $groupKey);

        if (isset($filters['is_active'])) {
            $query->where('is_active', (int) $filters['is_active']);
        }

        return $query->orderBy('sort_order')->orderBy('id')->get()->all();
    }

    public function getCodeById(int $codeId): ?object
    {
        return DB::table('reg_codes')->where('id', $codeId)->first();
    }

    public function existsCodeValue(int $churchId, string $groupKey, string $codeValue, ?int $excludeId = null): bool
    {
        return $this->existsBy('code_value', $churchId, $groupKey, $codeValue, $excludeId);
    }

    public function existsCodeLabel(int $churchId, string $groupKey, string $codeLabel, ?int $excludeId = null): bool
    {
        return $this->existsBy('code_label', $churchId, $groupKey, $codeLabel, $excludeId);
    }

    public function insertCode(array $data): int
    {
        return DB::table('reg_codes')->insertGetId($data);
    }

    /** 이미 있는 값은 건너뛴다 (동시에 두 화면이 기본값을 채워도 안전) */
    public function insertCodeIgnore(array $data): void
    {
        DB::table('reg_codes')->insertOrIgnore($data);
    }

    public function updateCode(int $codeId, array $data): void
    {
        DB::table('reg_codes')->where('id', $codeId)->update($data);
    }

    public function deleteCode(int $codeId): void
    {
        DB::table('reg_codes')->where('id', $codeId)->delete();
    }

    public function getMaxSortOrder(int $churchId, string $groupKey): int
    {
        return (int) DB::table('reg_codes')
            ->where('church_id', $churchId)
            ->where('group_key', $groupKey)
            ->max('sort_order');
    }

    /** 직접 추가한 값이 기본값보다 뒤에 보이도록 순서를 밀어 둔다 */
    public function moveCustomCodesAfter(int $churchId, string $groupKey, int $sortOrder): void
    {
        DB::table('reg_codes')
            ->where('church_id', $churchId)
            ->where('group_key', $groupKey)
            ->where('is_system', 0)
            ->where('sort_order', '<', $sortOrder)
            ->update(['sort_order' => $sortOrder]);
    }

    /**
     * 새가족으로 세는 교인구분 값 — 기본 교인구분 중 첫 번째.
     * 교회가 이름을 바꿔도 같은 항목을 가리킨다.
     */
    public function getNewcomerMemberType(int $churchId): string
    {
        $value = DB::table('reg_codes')
            ->where('church_id', $churchId)
            ->where('group_key', DefaultCodes::MEMBER_TYPE)
            ->where('is_system', 1)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->value('code_value');

        return $value ?? DefaultCodes::VALUES[DefaultCodes::MEMBER_TYPE][0];
    }

    // ─────────────── 교인 기록에서의 사용 ───────────────

    /** @return string[] 교인 기록에 쓰이고 있는 교인구분/직분 값 */
    public function getProfileValuesInUse(int $churchId, string $column): array
    {
        return $this->profileQuery($churchId)
            ->whereNotNull("p.$column")
            ->where("p.$column", '<>', '')
            ->distinct()
            ->pluck("p.$column")
            ->all();
    }

    public function countUsage(int $churchId, string $groupKey, string $codeValue): int
    {
        if ($groupKey === DefaultCodes::MEMBER_STATUS) {
            return DB::table('reg_members')
                ->where('church_id', $churchId)
                ->where('is_deleted', 0)
                ->where('status', $codeValue)
                ->count();
        }

        $column = DefaultCodes::PROFILE_COLUMNS[$groupKey] ?? null;

        return $column === null ? 0 : $this->profileQuery($churchId)->where("p.$column", $codeValue)->count();
    }

    public function renameProfileValue(int $churchId, string $column, string $from, string $to): int
    {
        return DB::table('reg_member_profiles as p')
            ->join('reg_members as m', 'm.id', '=', 'p.member_id')
            ->where('m.church_id', $churchId)
            ->where("p.$column", $from)
            ->update(["p.$column" => $to]);
    }

    private function profileQuery(int $churchId)
    {
        return DB::table('reg_member_profiles as p')
            ->join('reg_members as m', 'm.id', '=', 'p.member_id')
            ->where('m.church_id', $churchId)
            ->where('m.is_deleted', 0);
    }

    private function existsBy(string $column, int $churchId, string $groupKey, string $value, ?int $excludeId): bool
    {
        $query = DB::table('reg_codes')
            ->where('church_id', $churchId)
            ->where('group_key', $groupKey)
            ->where($column, $value);

        if ($excludeId !== null) {
            $query->where('id', '!=', $excludeId);
        }

        return $query->exists();
    }
}
