<?php

namespace App\Services;

use App\Constants\DefaultCodes;
use App\Constants\MemberStatus;
use App\Repositories\CodeRepository;

/**
 * 교회별 교인 기준(교인구분·직분·상태)에 기본값을 채워 둔다.
 * 설정 화면·선택 목록이 조회할 때마다 확인하므로 새 교회도 따로 손댈 것이 없다.
 */
class CodeDefaultService
{
    protected CodeRepository $codeRepository;

    public function __construct(CodeRepository $codeRepository)
    {
        $this->codeRepository = $codeRepository;
    }

    public function ensure(int $churchId, string $group): void
    {
        if (!DefaultCodes::isManaged($group)) {
            return;
        }

        if ($group === DefaultCodes::MEMBER_STATUS) {
            $this->ensureStatuses($churchId);
            return;
        }

        $this->ensureProfileCodes($churchId, $group);
    }

    /** 표준 상태는 통계·화면이 쓰는 값이라 빠진 것이 있으면 채운다 */
    private function ensureStatuses(int $churchId): void
    {
        $rows    = $this->codeRepository->getCodesByGroup($churchId, DefaultCodes::MEMBER_STATUS);
        $byValue = array_column(array_map(fn ($r) => (array) $r, $rows), null, 'code_value');

        $order = 0;
        $added = false;
        foreach (MemberStatus::labels() as $value => $label) {
            $order++;
            if (isset($byValue[$value])) {
                continue;
            }
            $this->codeRepository->insertCodeIgnore($this->row($churchId, DefaultCodes::MEMBER_STATUS, $value, $label, $order, true));
            $added = true;
        }

        if ($added) {
            $this->codeRepository->moveCustomCodesAfter($churchId, DefaultCodes::MEMBER_STATUS, $order + 1);
        }
    }

    private function ensureProfileCodes(int $churchId, string $group): void
    {
        $rows      = $this->codeRepository->getCodesByGroup($churchId, $group);
        $byValue   = array_column(array_map(fn ($r) => (array) $r, $rows), null, 'code_value');
        $hasSystem = (bool) array_filter($rows, fn ($r) => (int) $r->is_system === 1);
        $defaults  = DefaultCodes::VALUES[$group];
        $after     = count($defaults) + 1;

        // 기본값이 한 번도 채워지지 않은 교회만 — 채운 뒤에는 이름을 바꿔도 다시 넣지 않는다
        if (!$hasSystem) {
            foreach ($defaults as $i => $value) {
                if (isset($byValue[$value])) {
                    $this->codeRepository->updateCode((int) $byValue[$value]['id'], ['is_system' => 1, 'sort_order' => $i + 1]);
                } else {
                    $this->codeRepository->insertCodeIgnore($this->row($churchId, $group, $value, $value, $i + 1, true));
                    $byValue[$value] = true;
                }
            }
            $this->codeRepository->moveCustomCodesAfter($churchId, $group, $after);
        }

        // 교인 기록에 이미 쓰이고 있는데 목록에 없는 값도 관리할 수 있게 넣는다
        $labels = array_column(array_map(fn ($r) => (array) $r, $rows), 'code_value');
        foreach ($this->codeRepository->getProfileValuesInUse($churchId, DefaultCodes::PROFILE_COLUMNS[$group]) as $value) {
            if (isset($byValue[$value]) || in_array($value, $labels, true)) {
                continue;
            }
            $this->codeRepository->insertCodeIgnore($this->row($churchId, $group, $value, $value, $after, false));
        }
    }

    private function row(int $churchId, string $group, string $value, string $label, int $sortOrder, bool $system): array
    {
        return [
            'church_id'  => $churchId,
            'group_key'  => $group,
            'code_value' => $value,
            'code_label' => $label,
            'sort_order' => $sortOrder,
            'is_active'  => 1,
            'is_system'  => $system ? 1 : 0,
        ];
    }
}
