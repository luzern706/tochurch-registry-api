<?php
// 신고 처리 결과를 신고자에게 알리는 도우미(두레이 05-05 A-3) — 앱 알림함(gh_notifications, type='report_resolved').
// 신고 한 건이 끝날 때 그 신고를 한 사람에게 건당 1회, 같은 대상을 신고한 사람 모두에게 보낸다.
// 문구는 세 가지뿐이고 조치 내용·상대 정보(작성자 등)는 담지 않는다. 회원 신고는 제목 대신 「닉네임」 님.
// 04_gh_registry_api(교회 관리자 처리)에도 같은 이름 파일이 있다 — 문구·규칙을 함께 맞춘다.

namespace App\Helpers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReportResultNotifier
{
    /** 처리완료(블라인드·삭제·경고 등 조치) */
    public const ACTION = 'action';
    /** 반려 */
    public const REJECT = 'reject';
    /** 작성자 정리(작성자가 마감하거나 고침 — 낮음 등급 자동 종결, B-1) */
    public const AUTHOR = 'author';

    private const TITLE_MAX = 20;

    /**
     * @param int[]  $seqs    알릴 신고 건(gh_report.seq) — 이미 끝난 지난 건이 섞이지 않게 호출하는 쪽에서 이번에 끝난 건만 넘긴다
     * @param string $outcome ACTION | REJECT | AUTHOR
     * @return int 보낸 알림 수
     */
    public static function notify(array $seqs, string $outcome): int
    {
        $seqs = array_values(array_unique(array_filter(array_map('intval', $seqs))));
        if (empty($seqs) || !in_array($outcome, [self::ACTION, self::REJECT, self::AUTHOR], true)) {
            return 0;
        }

        $sent = 0;
        try {
            $hasSeqCol = Schema::hasColumn('gh_notifications', 'report_seq');
            $reports = DB::table('gh_report')->whereIn('seq', $seqs)->whereNotNull('account_no')
                ->get(['seq', 'account_no', 'target_type', 'content_no', 'comment_no', 'target_account_no']);

            $cache = [];
            foreach ($reports as $r) {
                $info = $cache[$r->target_type . ':' . ($r->content_no ?: $r->comment_no ?: $r->target_account_no)] ??= self::targetInfo($r);
                if ($info === null) {
                    continue;
                }
                // 내 글·내 계정을 스스로 신고한 건(자동 반려)은 알리지 않는다
                if ($info['author_account_no'] !== null && $info['author_account_no'] === (int) $r->account_no) {
                    continue;
                }
                // 같은 신고 건에 이미 보낸 알림이 있으면 다시 보내지 않는다(건당 1회)
                if ($hasSeqCol && DB::table('gh_notifications')->where('type', 'report_resolved')->where('report_seq', $r->seq)->where('account_no', $r->account_no)->exists()) {
                    continue;
                }

                DB::table('gh_notifications')->insert(($hasSeqCol ? ['report_seq' => (int) $r->seq] : []) + [
                    'account_no' => (int) $r->account_no,
                    'type' => 'report_resolved',
                    'source' => 'moderation',
                    'actor_account_no' => null,
                    'actor_nickname' => '운영자',
                    'board_no' => $info['board_no'],
                    'content_no' => $info['content_no'],
                    'content_title' => $info['label'],
                    'comment_excerpt' => mb_substr(self::message($outcome, $r->target_type, $info['label']), 0, 255),
                    'is_read' => 0,
                    'registered' => now(),
                ]);
                $sent++;
            }
        } catch (\Throwable $e) {
            LogHelper::logWrite('[ReportResultNotifier] 알림 실패: ' . $e->getMessage(), 'moderation');
        }

        return $sent;
    }

    /** 알림 문구 — 조치·반려·작성자 정리 */
    public static function message(string $outcome, string $targetType, string $label): string
    {
        // 회원 신고는 「닉네임」 님, 글·댓글은 「제목 20자…」
        $quoted = $targetType === 'member' ? "「{$label}」 님" : "「{$label}」";
        $obj = $targetType === 'member' ? $quoted . '을' : $quoted . self::josaEulReul($label);

        return match ($outcome) {
            self::REJECT => "신고하신 {$obj} 확인했지만 운영 원칙 위반으로 보기 어려워 그대로 두었어요. 다른 문제가 있으면 다시 알려 주세요.",
            self::AUTHOR => "신고하신 {$obj} 작성자가 마감하거나 고쳤어요. 알려 주셔서 감사합니다.",
            default => '신고하신 ' . ($targetType === 'comment' ? '댓글 ' : ($targetType === 'member' ? '회원 ' : '게시글 ')) . "{$obj} 확인하고 운영 원칙에 따라 조치했어요. 함께 지켜 주셔서 감사합니다.",
        };
    }

    /** 받침이 있으면 을, 없으면 를 (… 같은 기호·숫자·영문은 마지막 한글 기준, 한글이 없으면 을) */
    private static function josaEulReul(string $label): string
    {
        // 끝의 문장부호·기호(? ! … 」 ) 등)를 걷어 내고 마지막 글자로 판단한다
        $text = (string) preg_replace('/[^\p{L}\p{N}]+$/u', '', $label);
        if ($text === '') {
            return '을';
        }
        $last = mb_substr($text, -1);
        $code = mb_ord($last, 'UTF-8');
        if ($code >= 0xAC00 && $code <= 0xD7A3) {
            return (($code - 0xAC00) % 28) === 0 ? '를' : '을';
        }

        return '을';
    }

    /** 신고 대상의 표시 이름·이동 정보·작성자. 대상을 못 찾으면 null(알리지 않음) */
    private static function targetInfo(object $r): ?array
    {
        if ($r->target_type === 'member') {
            $nick = DB::table('gh_account')->where('account_no', $r->target_account_no)->value('nickname');

            return ['label' => self::clip((string) $nick), 'board_no' => null, 'content_no' => null, 'author_account_no' => $r->target_account_no ? (int) $r->target_account_no : null];
        }
        if ($r->target_type === 'comment') {
            $c = DB::table('gh_new_board_comment')->where('comment_no', $r->comment_no)->first(['comment', 'content_no', 'account_no']);
            if (!$c) {
                return null;
            }
            $post = DB::table('gh_new_board_content')->where('content_no', $c->content_no)->first(['board_no']);

            return ['label' => self::clip((string) $c->comment), 'board_no' => $post->board_no ?? null, 'content_no' => (int) $c->content_no, 'author_account_no' => $c->account_no ? (int) $c->account_no : null];
        }
        $p = DB::table('gh_new_board_content')->where('content_no', $r->content_no)->first(['title', 'board_no', 'account_no']);
        if (!$p) {
            return null;
        }

        return ['label' => self::clip((string) $p->title), 'board_no' => $p->board_no, 'content_no' => (int) $r->content_no, 'author_account_no' => $p->account_no ? (int) $p->account_no : null];
    }

    /** 태그·줄바꿈을 걷어 내고 20자까지 + … */
    private static function clip(string $text): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', strip_tags($text)));
        if ($text === '') {
            return '(제목 없음)';
        }

        return mb_strlen($text) > self::TITLE_MAX ? mb_substr($text, 0, self::TITLE_MAX) . '…' : $text;
    }
}
