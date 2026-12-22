<?php

namespace App\Repositories;

use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * 헌금·지출 항목 (reg_finance_categories).
 * 기록은 항목 번호(category_id)로 잇고, category 컬럼에는 현재 이름을 함께 둔다.
 */
class FinanceCategoryRepository
{
    private const RECORD_TABLES = [
        'offering' => 'reg_offering_records',
        'expense'  => 'reg_expense_records',
    ];

    public function getList(int $churchId, string $kind): array
    {
        return DB::table('reg_finance_categories')
            ->where('church_id', $churchId)
            ->where('kind', $kind)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name', 'budget_group', 'sort_order', 'is_active'])
            ->map(fn ($r) => [
                'category_id'  => (int) $r->id,
                'name'         => $r->name,
                'budget_group' => $r->budget_group,
                'sort_order'   => (int) $r->sort_order,
                'is_active'    => (int) $r->is_active,
            ])
            ->all();
    }

    public function getById(int $categoryId): ?stdClass
    {
        return DB::table('reg_finance_categories')->where('id', $categoryId)->first();
    }

    public function findByName(int $churchId, string $kind, string $name): ?stdClass
    {
        return DB::table('reg_finance_categories')
            ->where('church_id', $churchId)
            ->where('kind', $kind)
            ->where('name', $name)
            ->first();
    }

    public function insert(array $data): int
    {
        return (int) DB::table('reg_finance_categories')->insertGetId($data);
    }

    /** 같은 이름이 있으면 건너뛴다 */
    public function insertIgnore(array $data): void
    {
        DB::table('reg_finance_categories')->insertOrIgnore($data);
    }

    public function update(int $categoryId, array $data): void
    {
        DB::table('reg_finance_categories')->where('id', $categoryId)->update($data);
    }

    public function getMaxSortOrder(int $churchId, string $kind): int
    {
        return (int) DB::table('reg_finance_categories')
            ->where('church_id', $churchId)
            ->where('kind', $kind)
            ->max('sort_order');
    }

    /** @return string[] 아직 항목 번호가 없는 기록의 항목 이름 */
    public function getUnlinkedNames(int $churchId, string $kind): array
    {
        return DB::table(self::RECORD_TABLES[$kind])
            ->where('church_id', $churchId)
            ->whereNull('category_id')
            ->whereRaw("TRIM(category) <> ''")
            ->selectRaw('DISTINCT TRIM(category) as name')
            ->pluck('name')
            ->all();
    }

    /** 번호 없는 기록을 같은 이름의 항목에 잇는다 */
    public function linkRecords(int $churchId, string $kind): void
    {
        DB::table(self::RECORD_TABLES[$kind] . ' as r')
            ->join('reg_finance_categories as c', function ($join) use ($kind) {
                $join->on('c.church_id', '=', 'r.church_id')
                    ->where('c.kind', '=', $kind)
                    ->on('c.name', '=', DB::raw('TRIM(r.category)'));
            })
            ->where('r.church_id', $churchId)
            ->whereNull('r.category_id')
            ->update(['r.category_id' => DB::raw('c.id'), 'r.category' => DB::raw('c.name')]);
    }

    /** 이름을 바꾸면 과거 기록에도 반영한다 */
    public function renameRecords(int $churchId, string $kind, int $categoryId, string $name): void
    {
        DB::table(self::RECORD_TABLES[$kind])
            ->where('church_id', $churchId)
            ->where('category_id', $categoryId)
            ->update(['category' => $name]);
    }
}
