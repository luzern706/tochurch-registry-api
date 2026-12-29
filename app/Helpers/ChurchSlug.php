<?php

namespace App\Helpers;

/**
 * 교회 공개 주소(tochurch.org/{slug}) 형식·예약어 검사.
 *
 * 규칙(두레이 "교회 페이지 경로 주소" + 「파비콘과 검색개발」 12/21 답변):
 *  - 한글(가-힣), 소문자 영문 a-z, 숫자 0-9, 하이픈(-) / 3~30자 / 앞뒤·연속 하이픈 불가
 *    / 대문자는 소문자로, 한글 자모 분리 입력(NFD)은 완성형(NFC)으로 정규화
 *  - 자동 발급: 교회 이름 → 이름-시군구 → 이름-시군구-2 … (fromName·candidates)
 *  - 도메인 루트 경로를 교회에 내주므로 시스템·웹 라우트와 충돌하는 예약어는 발급 불가
 *
 * ※ 03_gh_www_api · 04_gh_registry_api 에도 같은 파일(App\Helpers\ChurchSlug)이 있다 — 세 프로젝트를 같이 고쳐야 한다.
 * ※ 웹(03_gh_www_front_renewal) 라우트를 추가하면 RESERVED 에도 추가한다.
 */
class ChurchSlug
{
    public const REGEX = '/^(?!-)(?!.*--)[a-z0-9가-힣-]{3,30}(?<!-)$/u';

    public const MAX_LENGTH = 30;

    /** 오피스에서 주소를 바꿀 수 있는 간격(일). 예전 주소는 계속 잠기므로 자주 바꾸지 못하게 한다. */
    public const CHANGE_INTERVAL_DAYS = 30;

    /** 그대로 일치하면 막는 예약어 */
    private const RESERVED = [
        // 시스템·운영
        'admin', 'administrator', 'api', 'app', 'apps', 'auth', 'login', 'logout', 'signup', 'signin', 'oauth',
        'root', 'system', 'manager', 'staff', 'office', 'registry', 'chat', 'cdn', 'dev', 'stage', 'staging', 'prod',
        // 서비스 기능
        'search', 'church', 'churches', 'board', 'community', 'market', 'qna', 'heritage', 'notice', 'notices',
        // 정적·메타
        'static', 'assets', 'asset', 'images', 'image', 'img', 'css', 'js', 'favicon', 'robots', 'sitemap', 'well-known',
        // 정책·기타
        'terms', 'privacy', 'help', 'support', 'about', 'contact', 'www', 'mail', 'test', 'tochurch', 'null', 'undefined',
        // 웹(03_gh_www_front_renewal) 최상위 경로
        'alarm', 'camp', 'cult-alert', 'debate', 'devotion', 'education', 'find', 'home', 'join', 'latest', 'main',
        'mypage', 'photos', 'popular', 'profile', 'promo', 'register', 'report', 'sermon', 'suggest', 'talent',
        'testimony', 'together', 'jobseek', 'meet-place', 'place-find', 'praise-share', 'pray-together',
        'resource-share', 'space-share', 'think-space', 'lecture-archive', 'instrument-qna', 'free-board',
        'password-reset', 'pastor-register', 'family-faith', 'faith-story', 'faith-faq', 'faith-qna', 'av-qna',
        'church-news', 'church-rent', 'church-sale', 'church-yard', 'church-register', 'bible',
        // 업로드·정적·결제·광고·운영 사칭(두레이 11/25 요청)
        'upload', 'uploads', 'files', 'index', 'html', 'pay', 'payment', 'donate', 'ads', 'operator', 'kyohoero',
        // 한글 예약어(서비스·화면 이름)
        '교회로', '관리자', '운영자', '운영팀', '고객센터', '교회찾기', '마이페이지', '공지사항', '게시판', '커뮤니티',
        '오피스', '교회로오피스', '로그인', '회원가입',
    ];

    /** 앱 화면 최상위 경로 전체(-detail·-write·-done 포함) — _release_tools/gen_slug_reserved.py 로 App.jsx 에서 생성 */
    private const ROUTE_SEGMENTS = [
        'alarm', 'auth', 'av-qna', 'av-qna-detail', 'av-qna-write', 'bible', 'bible-archive', 'bible-chart',
        'bible-done', 'bible-free', 'bible-goal', 'bible-join', 'bible-noti', 'bible-plans', 'bible-progress',
        'bible-read', 'bible-room', 'bible-room-manage', 'bible-room-new', 'bible-room-schedule', 'bible-rooms',
        'bible-start', 'bible-today', 'board', 'board-detail', 'board-write', 'camp', 'camp-detail', 'camp-
        done', 'camp-write', 'chat', 'church-introduce', 'church-invite', 'church-news', 'church-news-detail',
        'church-news-write', 'church-noti', 'church-register', 'church-register-admin', 'church-register-new',
        'church-register-resubmit', 'church-rent', 'church-rent-detail', 'church-rent-done', 'church-rent-
        write', 'church-sale', 'church-sale-detail', 'church-sale-done', 'church-sale-write', 'church-yard',
        'church-yard-detail', 'church-yard-write', 'counsel', 'cult-alert', 'cult-alert-detail', 'cult-alert-
        write', 'debate', 'debate-detail', 'debate-write', 'devotion', 'devotion-detail', 'devotion-write',
        'education', 'education-detail', 'education-done', 'education-write', 'faith-faq', 'faith-faq-detail',
        'faith-faq-write', 'faith-qna', 'faith-qna-detail', 'faith-qna-write', 'faith-story', 'faith-story-
        detail', 'faith-story-write', 'family-faith', 'family-faith-detail', 'family-faith-write', 'find',
        'free-board', 'free-board-detail', 'free-board-write', 'home', 'instrument-qna', 'instrument-qna-
        detail', 'instrument-qna-write', 'jobseek', 'jobseek-detail', 'jobseek-done', 'jobseek-offer-done',
        'jobseek-write', 'join', 'latest', 'lecture-archive', 'lecture-archive-detail', 'lecture-archive-write',
        'login', 'main', 'market', 'market-applicants', 'market-apply', 'market-apply-done', 'market-detail',
        'market-done', 'market-guide', 'market-needs', 'market-stories', 'market-write', 'meet-place', 'meet-
        place-detail', 'meet-place-done', 'meet-place-write', 'mypage', 'mypage-activity', 'mypage-blocks',
        'mypage-chat', 'mypage-chat-room', 'mypage-church-cert', 'mypage-church-select', 'mypage-consent',
        'mypage-consent-done', 'mypage-email', 'mypage-inquiry', 'mypage-inquiry-detail', 'mypage-inquiry-list',
        'mypage-inquiry-write', 'mypage-nickname', 'mypage-noti', 'mypage-noti-dnd', 'mypage-noti-preview',
        'mypage-notice', 'mypage-notice-detail', 'mypage-password', 'mypage-password-done', 'mypage-phone',
        'mypage-privacy', 'mypage-privacy-detail', 'mypage-privacy-status', 'mypage-profile-edit', 'mypage-
        profile-edit-done', 'mypage-scrap', 'mypage-terms', 'mypage-terms-agree', 'mypage-terms-detail',
        'mypage-visibility', 'mypage-withdraw', 'notice', 'notice-detail', 'p02', 'p03', 'p04', 'p05', 'p06',
        'p07', 'p08', 'p09', 'p10', 'p11', 'p12', 'p13', 'p14', 'p15', 'p16', 'p17', 'p18', 'password-reset',
        'password-reset-confirm', 'pastor-register', 'photos', 'place-find', 'place-find-detail', 'place-find-
        done', 'place-find-write', 'popular', 'praise-share', 'praise-share-detail', 'praise-share-write',
        'pray-together', 'pray-together-detail', 'pray-together-write', 'profile', 'promo', 'promo-detail',
        'promo-write', 'qna', 'qna-detail', 'qna-write', 'recruit-church', 'recruit-church-apply', 'recruit-
        church-apply-done', 'recruit-church-detail', 'recruit-church-done', 'recruit-church-write', 'recruit-
        company', 'recruit-company-apply', 'recruit-company-apply-done', 'recruit-company-detail', 'recruit-
        company-done', 'recruit-company-write', 'recruit-pastor', 'recruit-pastor-apply', 'recruit-pastor-apply-
        done', 'recruit-pastor-detail', 'recruit-pastor-done', 'recruit-pastor-write', 'register', 'register-
        church', 'register-church-confirm', 'register-info', 'register-type', 'report', 'resource-share',
        'resource-share-detail', 'resource-share-write', 'sermon', 'sermon-detail', 'sermon-write', 'space-
        share', 'space-share-applicants', 'space-share-apply', 'space-share-apply-done', 'space-share-detail',
        'space-share-done', 'space-share-review', 'space-share-write', 'suggest', 'suggest-detail', 'suggest-
        write', 'talent', 'talent-applicants', 'talent-apply', 'talent-apply-done', 'talent-detail', 'talent-
        done', 'talent-review', 'talent-write', 'testimony', 'testimony-detail', 'testimony-write', 'think-
        space', 'think-space-detail', 'think-space-write', 'together', 'together-applicants', 'together-apply',
        'together-apply-done', 'together-detail', 'together-done', 'together-review', 'together-write',
        'welcome',
    ];

    /** 이 접미어로 끝나면 막는 앱 화면 접미어(앞으로 생길 -detail·-write·-done 화면 대비) */
    private const RESERVED_SUFFIXES = ['-detail', '-write', '-done', '-edit', '-apply', '-applicants', '-review'];

    /** 이 접두어 + 하이픈으로 시작하면 막는 예약 접두어(웹 라우트 계열) */
    private const RESERVED_PREFIXES = [
        'mypage', 'church', 'recruit', 'market', 'faith', 'board', 'camp', 'jobseek', 'meet', 'place', 'praise',
        'pray', 'resource', 'space', 'talent', 'together', 'register', 'password', 'admin', 'api', 'bible',
    ];

    /**
     * 부분 일치로 막는 금칙어 — 서비스·운영 사칭, 욕설·음란, 이단 단체명(로마자 표기).
     * 짧은 일반 단어(sex 등)는 오탐(essex)이 커서 넣지 않는다. 필요하면 여기에만 추가한다.
     */
    private const BLOCKED_SUBSTRINGS = [
        // 서비스·운영 사칭
        'tochurch', 'gyohyero', 'gyohoero', 'kyohyero', 'official', 'moderator', 'customer-service',
        // 욕설·음란
        'fuck', 'shit', 'bitch', 'porn', 'nigger', 'nigga', 'cunt', 'asshole', 'ssibal', 'sibal', 'jonna',
        // 이단·사이비 단체명(로마자)
        'shincheonji', 'shinchunji', 'sinchonji', 'wmscog', 'ahnsahnghong', 'jmsmoon', 'daesoonjinri',
        'unificationchurch', 'mormon', 'jehovah',
        // 한글 사칭·욕설·이단 단체명 (실제 교회 이름과 겹치기 쉬운 짧은 말은 넣지 않는다)
        '교회로공식', '교회로운영', '교회로관리', '씨발', '씨팔', '병신', '개새끼', '섹스', '포르노',
        '신천지', '안상홍', '여호와의증인', '몰몬', '만민중앙', '장막성전', '구원파', '하나님의교회세계복음',
    ];

    public static function normalize(?string $slug): string
    {
        $s = trim((string) $slug);
        if (class_exists(\Normalizer::class)) {
            $nfc = \Normalizer::normalize($s, \Normalizer::FORM_C);
            if ($nfc !== false) {
                $s = $nfc;
            }
        }
        return mb_strtolower($s, 'UTF-8');
    }

    /** 교회 이름(또는 지역명)을 주소 조각으로 — 띄어쓰기·구분 기호는 하이픈, 그 밖의 특수문자는 뺀다 */
    public static function fromName(?string $name): string
    {
        $s = self::normalize($name);
        // 한글 낱말 사이 띄어쓰기는 붙이고(행복샘 교회 → 행복샘교회), 그 밖의 띄어쓰기는 아래에서 하이픈
        $s = (string) preg_replace('/(?<=[가-힣])\s+(?=[가-힣])/u', '', $s);
        $s = (string) preg_replace('/[\s_.,·ㆍ・\/\\\\&+|()\[\]{}:;~\-]+/u', '-', $s);
        $s = (string) preg_replace('/[^a-z0-9가-힣-]+/u', '', $s);
        $s = (string) preg_replace('/-{2,}/', '-', $s);
        return trim(mb_substr(trim($s, '-'), 0, self::MAX_LENGTH), '-');
    }

    /** 시/군/구 표기 — "수원시 팔달구" → 수원, "가평군" → 가평, "중구" → 중구 */
    public static function regionLabel(?string $sigungu): string
    {
        $first = preg_split('/\s+/u', trim((string) $sigungu))[0] ?? '';
        $short = (string) preg_replace('/(특별자치시|특별자치도|시|군)$/u', '', $first);
        return self::fromName(mb_strlen($short) >= 2 ? $short : $first);
    }

    /**
     * 자동 발급 후보를 우선순위대로 — 이름, 이름-시군구, 이름-시군구-2 … -99. 30자를 넘지 않게 이름 쪽을 줄인다.
     * 형식·예약어·중복 검사는 호출하는 쪽에서 한다.
     *
     * @return array<int, string>
     */
    public static function candidates(?string $churchName, ?string $sigungu): array
    {
        $base = self::fromName($churchName);
        if ($base === '') {
            return [];
        }
        $region = self::regionLabel($sigungu);
        $join = fn (string $suffix): string => rtrim(mb_substr($base, 0, self::MAX_LENGTH - mb_strlen($suffix)), '-') . $suffix;

        $out = [$base];
        $stem = $region !== '' ? '-' . $region : '';
        if ($stem !== '') {
            $out[] = $join($stem);
        }
        for ($i = 2; $i <= 99; $i++) {
            $out[] = $join($stem . '-' . $i);
        }
        return $out;
    }

    /** @return string|null  null=사용 가능 / 'INVALID_FORMAT' / 'RESERVED' / 'BLOCKED' */
    public static function validate(string $slug): ?string
    {
        if (!preg_match(self::REGEX, $slug)) {
            return 'INVALID_FORMAT';
        }
        if (self::isReserved($slug)) {
            return 'RESERVED';
        }
        if (self::isBlocked($slug)) {
            return 'BLOCKED';
        }
        return null;
    }

    /** 금칙어·사칭 포함 여부 (하이픈 제거본도 검사해 t-o-church 같은 우회를 막는다) */
    public static function isBlocked(string $slug): bool
    {
        $plain = str_replace('-', '', $slug);
        foreach (self::BLOCKED_SUBSTRINGS as $word) {
            $w = str_replace('-', '', $word);
            if (str_contains($slug, $word) || str_contains($plain, $w)) {
                return true;
            }
        }
        return false;
    }

    public static function isReserved(string $slug): bool
    {
        if (in_array($slug, self::RESERVED, true) || in_array($slug, self::ROUTE_SEGMENTS, true)) {
            return true;
        }
        foreach (self::RESERVED_SUFFIXES as $suffix) {
            if (str_ends_with($slug, $suffix)) {
                return true;
            }
        }
        // p02, p17 같은 웹 시안 경로
        if (preg_match('/^p\d{2}$/', $slug)) {
            return true;
        }
        foreach (self::RESERVED_PREFIXES as $prefix) {
            if (str_starts_with($slug, $prefix . '-')) {
                return true;
            }
        }
        return false;
    }

    public static function message(string $reason): string
    {
        return match ($reason) {
            'INVALID_FORMAT' => '한글·영문 소문자·숫자·하이픈(-)만 3~30자로 입력해 주세요. 하이픈은 처음·끝·연속으로 쓸 수 없습니다.',
            'RESERVED' => '시스템에서 사용하는 주소라 쓸 수 없습니다.',
            'BLOCKED' => '사용할 수 없는 단어가 포함되어 있거나 서비스·운영을 사칭할 수 있는 주소입니다.',
            'DUPLICATE' => '이미 다른 교회가 사용 중인 주소입니다.',
            'USED_BEFORE' => '예전에 쓰던 주소라 사용할 수 없습니다.',
            'TOO_SOON' => '주소는 ' . self::CHANGE_INTERVAL_DAYS . '일에 한 번만 바꿀 수 있습니다.',
            default => '사용할 수 없는 주소입니다.',
        };
    }
}
