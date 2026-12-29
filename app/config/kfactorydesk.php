<?php

// Kurage Factory Desk（kfactorydesk）の設定（2026-12-28）
return [
    // 管理者にする人のメールアドレス（カンマ区切り）。役割に関係なく管理者として扱う（最初の1人を作るため）
    'admin_emails' => array_values(array_filter(array_map('trim', explode(',', (string) env('KFACTORYDESK_ADMIN_EMAILS', ''))))),

    // 稼働の時間（計画はこの中にだけ置く）。曜日は 0=日 … 6=土
    'work_start' => (string) env('KFACTORYDESK_WORK_START', '08:00'),
    'work_end' => (string) env('KFACTORYDESK_WORK_END', '17:00'),
    'workdays' => (string) env('KFACTORYDESK_WORKDAYS', '1,2,3,4,5'),

    // 計画のエンジン: builtin=内蔵（前詰め・これだけで動く）／frepple=frePPLe（別に動かしている frePPLe に API でつなぐ）
    'engine' => (string) env('KFACTORYDESK_ENGINE', 'builtin'),
    //   ortools=OR-Tools（solver/ のソルバーにつなぐ。前の計画からなるべく動かさない組み直し・段取りを減らす並べ方）
    'ortools' => [
        'url' => rtrim((string) env('KFACTORYDESK_ORTOOLS_URL', ''), '/'),
        'token' => (string) env('KFACTORYDESK_ORTOOLS_TOKEN', ''),
        'seconds' => (int) env('KFACTORYDESK_ORTOOLS_SECONDS', 15),   // 解くのにかけてよい秒
        'quiet' => (float) env('KFACTORYDESK_ORTOOLS_QUIET', 3),   // この秒数のあいだ答えが良くならなければ切り上げる（段取りを減らすときは2倍。0 なら最後まで）
    ],
    // エンジンにつながらないとき、内蔵のエンジンで組む（記録に、内蔵で組んだことと理由が残る）
    'engine_fallback' => (bool) env('KFACTORYDESK_ENGINE_FALLBACK', false),
    'frepple' => [
        'url' => rtrim((string) env('KFACTORYDESK_FREPPLE_URL', ''), '/'),
        'user' => (string) env('KFACTORYDESK_FREPPLE_USER', ''),
        'password' => (string) env('KFACTORYDESK_FREPPLE_PASSWORD', ''),
        // frePPLe の SECRET_KEY（/etc/frepple/djangosettings.py）。入れると、パスワードの代わりに署名つきのトークンで通す。
        // パスワードだと frePPLe が要求のたびに確かめ直し、1回 0.44 秒かかる（トークンは 0.01 秒・2026-12-28 実測）
        'secret' => (string) env('KFACTORYDESK_FREPPLE_SECRET', ''),
    ],

    // ログイン: 社員番号とパスワード（password）／Google Workspace（google）／Microsoft 365（microsoft）
    'auth' => (string) env('KFACTORYDESK_AUTH', 'password'),
    'oidc' => [
        'client_id' => (string) env('KFACTORYDESK_OIDC_CLIENT_ID', ''),
        'client_secret' => (string) env('KFACTORYDESK_OIDC_CLIENT_SECRET', ''),
        // Google Workspace: 自社のドメイン（例 example.co.jp）。これと違うドメインのアカウントは入れない
        'google_hd' => (string) env('KFACTORYDESK_GOOGLE_HD', ''),
        // Microsoft 365: 自社のテナントID（GUID）。無ければ入れない
        'ms_tenant' => (string) env('KFACTORYDESK_MS_TENANT', ''),
    ],
    // ログインの失敗が続いたら止める（同じIDで5回・同じ接続元で20回、15分のうちに間違えたら15分）
    'login_max_per_id' => (int) env('KFACTORYDESK_LOGIN_MAX_PER_ID', 5),
    'login_max_per_ip' => (int) env('KFACTORYDESK_LOGIN_MAX_PER_IP', 20),
    'login_window' => (int) env('KFACTORYDESK_LOGIN_WINDOW', 900),

    // AI の入口（POST /mcp）の合言葉。空なら HTTP の入口は使えない（SSH の入口 php artisan kfactorydesk:mcp-call は使える）
    'mcp_token' => (string) env('KFACTORYDESK_MCP_TOKEN', ''),

    // 倉庫管理（Kurage Warehouse Desk）とつなぐ。url と token を書いたときだけ動く（php artisan kfactorydesk:warehouse-sync）
    'warehouse' => [
        'url' => rtrim((string) env('KFACTORYDESK_WAREHOUSE_URL', ''), '/'),       // 倉庫管理の公開する URL
        'token' => (string) env('KFACTORYDESK_WAREHOUSE_TOKEN', ''),               // 倉庫管理の KWAREHOUSEDESK_LINK_TOKEN と同じ合言葉
        'code' => (string) env('KFACTORYDESK_WAREHOUSE_CODE', ''),                 // 倉庫の番号（空なら、倉庫管理の最初の倉庫）
    ],

    // 公開デモのときだけ true
    'demo' => (bool) env('KFACTORYDESK_DEMO', false),
    'demo_password' => (string) env('KFACTORYDESK_DEMO_PASSWORD', ''),
    // デモのログイン（ログインID）
    'demo_users' => [
        'staff' => 'F1003',
        'chief' => 'F1001',
        'admin' => 'F9001',
    ],
];
