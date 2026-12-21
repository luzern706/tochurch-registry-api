<?php

return [
    'secret' => env('JWT_SECRET', ''),
    'ttl'    => env('JWT_TTL', 3600),

    // 관리자 로그인 만료(초). 「로그인 상태 유지」를 끄면 session_ttl 이며 사용 중에는 화면이 연장한다
    // (화면의 미사용 자동 로그아웃 60분보다 길어야 한다). 켜면 remember_ttl 동안 유지.
    'session_ttl'  => env('JWT_SESSION_TTL', 4200),
    'remember_ttl' => env('JWT_REMEMBER_TTL', 604800),
];
