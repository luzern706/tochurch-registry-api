<?php

namespace App\Helpers;

/** 화면 목록용 개인정보 가림. 원문은 열람 기록을 남기는 API 로만 돌려준다. */
class PrivacyMask
{
    /** 010-1234-5678 → 010-****-5678 */
    public static function phone(?string $phone): ?string
    {
        if ($phone === null || $phone === '') {
            return $phone;
        }

        $digits = preg_replace('/\D/', '', $phone);
        if (strlen($digits) < 9) {
            return str_repeat('*', max(strlen($digits), 4));
        }

        $head = substr($digits, 0, str_starts_with($digits, '02') ? 2 : 3);

        return $head . '-****-' . substr($digits, -4);
    }

    /** hong@gmail.com → ho****@gmail.com */
    public static function email(?string $email): ?string
    {
        if ($email === null || $email === '') {
            return $email;
        }

        [$local, $domain] = array_pad(explode('@', $email, 2), 2, null);

        return mb_substr($local, 0, 2) . '****' . ($domain !== null ? '@' . $domain : '');
    }
}
