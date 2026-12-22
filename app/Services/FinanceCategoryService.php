<?php

namespace App\Services;

use App\Constants\AuditMenuCode;
use App\Constants\DefaultFinanceCategories;
use App\Constants\ExpenseCategoryGroup;
use App\Helpers\ApiResponse;
use App\Helpers\AuditLogHelper;
use App\Helpers\JwtHelper;
use App\Helpers\LogHelper;
use App\Repositories\FinanceCategoryRepository;
use App\Repositories\SettingRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * 헌금·지출 항목 관리. 항목은 지우지 않고 숨긴다(과거 기록이 가리키고 있으므로).
 */
class FinanceCategoryService
{
    /** 기본 항목을 채웠다는 표시 (reg_church_settings) */
    private const SEEDED_KEY = 'finance_categories_seeded_';

    /** 기록에서 옮겨 온 항목은 직접 순서를 정하기 전까지 뒤에 둔다 */
    private const MIGRATED_ORDER = 1000;

    protected FinanceCategoryRepository $categoryRepository;
    protected SettingRepository $settingRepository;

    public function __construct(
        FinanceCategoryRepository $categoryRepository,
        SettingRepository $settingRepository
    ) {
        $this->categoryRepository = $categoryRepository;
        $this->settingRepository  = $settingRepository;
    }

    /** 선택 목록·설정 화면 공용 — 숨긴 항목도 함께 주고 화면에서 거른다 */
    public function getList(string $kind): JsonResponse
    {
        try {
            $churchId = JwtHelper::getChurchIdFromRequest();
            if ($churchId === null) {
                return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
            }

            $this->ensure($churchId, $kind);

            return ApiResponse::success([
                'kind' => $kind,
                'list' => $this->categoryRepository->getList($churchId, $kind),
            ]);
        } catch (\Exception $e) {
            LogHelper::logWrite("[FinanceCategoryService] getList error: " . $e->getMessage(), "finance_category");
            return ApiResponse::fail('INTERNAL_ERROR', '항목 조회 중 오류가 발생했습니다.', 500);
        }
    }

    public function register(int $authMemberId, array $input): JsonResponse
    {
        try {
            $churchId = JwtHelper::getChurchIdFromRequest();
            if ($churchId === null) {
                return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
            }

            $kind = $input['kind'];
            $name = trim($input['name']);
            $this->ensure($churchId, $kind);

            if ($this->categoryRepository->findByName($churchId, $kind, $name) !== null) {
                return ApiResponse::fail('DUPLICATE_DATA', '이미 있는 항목입니다. 숨긴 항목이면 다시 켜 주세요.', 400);
            }

            $data = [
                'church_id'    => $churchId,
                'kind'         => $kind,
                'name'         => $name,
                'budget_group' => $kind === DefaultFinanceCategories::EXPENSE ? $input['budget_group'] : null,
                'sort_order'   => $this->categoryRepository->getMaxSortOrder($churchId, $kind) + 1,
                'is_active'    => 1,
            ];
            $newId = $this->categoryRepository->insert($data);

            AuditLogHelper::logCreate(
                memberId:    $authMemberId,
                churchId:    $churchId,
                menuCode:    AuditMenuCode::FINANCE_SETTING,
                summary:     $this->kindLabel($kind) . " 항목 추가: {$name}",
                targetId:    (string) $newId,
                targetLabel: $name,
                created:     $data,
            );

            return ApiResponse::success(['category_id' => $newId]);
        } catch (\Exception $e) {
            LogHelper::logWrite("[FinanceCategoryService] register error: " . $e->getMessage(), "finance_category");
            return ApiResponse::fail('INTERNAL_ERROR', '항목 추가 중 오류가 발생했습니다.', 500);
        }
    }

    public function update(int $authMemberId, array $input): JsonResponse
    {
        try {
            $churchId = JwtHelper::getChurchIdFromRequest();
            if ($churchId === null) {
                return ApiResponse::fail('TOKEN_INVALID', '인증이 필요합니다.', 401);
            }

            $categoryId = (int) $input['category_id'];
            $category   = $this->categoryRepository->getById($categoryId);
            if ($category === null || (int) $category->church_id !== $churchId) {
                return ApiResponse::fail('NOT_FOUND', '항목을 찾을 수 없습니다.', 404);
            }

            $data = [];
            $name = isset($input['name']) ? trim($input['name']) : '';
            if ($name !== '' && $name !== $category->name) {
                $same = $this->categoryRepository->findByName($churchId, $category->kind, $name);
                if ($same !== null && (int) $same->id !== $categoryId) {
                    return ApiResponse::fail('DUPLICATE_DATA', '이미 있는 항목 이름입니다.', 400);
                }
                $data['name'] = $name;
            }
            if ($category->kind === DefaultFinanceCategories::EXPENSE && !empty($input['budget_group'])) {
                $data['budget_group'] = $input['budget_group'];
            }
            if (isset($input['is_active'])) {
                $data['is_active'] = (int) (bool) $input['is_active'];
            }

            if (!empty($data)) {
                DB::transaction(function () use ($churchId, $categoryId, $category, $data) {
                    $this->categoryRepository->update($categoryId, $data);
                    if (isset($data['name'])) {
                        $this->categoryRepository->renameRecords($churchId, $category->kind, $categoryId, $data['name']);
                    }
                });

                AuditLogHelper::logUpdate(
                    memberId:      $authMemberId,
                    churchId:      $churchId,
                    menuCode:      AuditMenuCode::FINANCE_SETTING,
                    summary:       $this->kindLabel($category->kind) . " 항목 수정: {$category->name}",
                    targetId:      (string) $categoryId,
                    targetLabel:   $category->name,
                    before:        (array) $category,
                    after:         array_merge((array) $category, $data),
                    compareFields: array_keys($data),
                );
            }

            return ApiResponse::success(['category_id' => $categoryId]);
        } catch (\Exception $e) {
            LogHelper::logWrite("[FinanceCategoryService] update error: " . $e->getMessage(), "finance_category");
            return ApiResponse::fail('INTERNAL_ERROR', '항목 수정 중 오류가 발생했습니다.', 500);
        }
    }

    /**
     * 헌금·지출을 저장할 때 항목을 확정한다.
     * 번호(category_id)가 있으면 번호로, 없으면 이름이 같은 항목으로 찾는다.
     *
     * @param  int|null  $currentId  수정 중인 기록의 항목 — 숨긴 항목이라도 그대로 둘 수 있다
     * @return array{category_id:int, category:string}|null  고를 수 없는 항목이면 null
     */
    public function resolve(int $churchId, string $kind, ?int $categoryId, ?string $name, ?int $currentId = null): ?array
    {
        $this->ensure($churchId, $kind);

        $category = $categoryId !== null
            ? $this->categoryRepository->getById($categoryId)
            : $this->categoryRepository->findByName($churchId, $kind, trim((string) $name));

        if ($category === null || (int) $category->church_id !== $churchId || $category->kind !== $kind) {
            return null;
        }
        if ((int) $category->is_active !== 1 && (int) $category->id !== $currentId) {
            return null;
        }

        return ['category_id' => (int) $category->id, 'category' => $category->name];
    }

    /**
     * 기본 항목을 한 번 채우고, 번호 없는 기록(이전 방식으로 저장된 것)을 항목에 잇는다.
     */
    private function ensure(int $churchId, string $kind): void
    {
        $key = self::SEEDED_KEY . $kind;
        if (empty($this->settingRepository->getByKeys($churchId, [$key]))) {
            foreach (DefaultFinanceCategories::NAMES[$kind] as $i => $name) {
                $exists = $this->categoryRepository->findByName($churchId, $kind, $name);
                if ($exists === null) {
                    $this->categoryRepository->insertIgnore($this->row($churchId, $kind, $name, $i + 1));
                } elseif ((int) $exists->sort_order === self::MIGRATED_ORDER) {
                    $this->categoryRepository->update((int) $exists->id, ['sort_order' => $i + 1]);
                }
            }
            $this->settingRepository->upsert($churchId, $key, '1');
        }

        $unlinked = $this->categoryRepository->getUnlinkedNames($churchId, $kind);
        if (!empty($unlinked)) {
            foreach ($unlinked as $name) {
                $this->categoryRepository->insertIgnore($this->row($churchId, $kind, $name, self::MIGRATED_ORDER));
            }
            $this->categoryRepository->linkRecords($churchId, $kind);
        }
    }

    private function row(int $churchId, string $kind, string $name, int $sortOrder): array
    {
        return [
            'church_id'    => $churchId,
            'kind'         => $kind,
            'name'         => $name,
            'budget_group' => $kind === DefaultFinanceCategories::EXPENSE ? ExpenseCategoryGroup::groupOf($name) : null,
            'sort_order'   => $sortOrder,
            'is_active'    => 1,
        ];
    }

    private function kindLabel(string $kind): string
    {
        return $kind === DefaultFinanceCategories::EXPENSE ? '지출' : '헌금';
    }
}
