<?php

return [

    /*
    | University accounts are classified by exact domain.
    | Any other valid email address is an external requester,
    | provided Google can authenticate it.
    */
    'university_email_domains' => [
        'kkumail.com' => 'student',
        'kku.ac.th' => 'staff',
    ],

    'super_admin_emails' => array_values(array_filter(array_map(
        static fn (string $email): string => strtolower(trim($email)),
        explode(',', (string) env('SUPER_ADMIN_EMAILS', ''))
    ))),

    /*
    | Temporary testing aid: let Super Admin act as another user.
    | Keep this false outside the system-test window.
    */
    'impersonation_enabled' => (bool) env('IMPERSONATION_ENABLED', false),

    /*
    | Staff directory used by Super Admin when assigning roles before first login.
    */
    'apihub' => [
        'url' => rtrim((string) env('SCIKKU_APIHUB_URL', 'https://sci.kku.ac.th/apihub'), '/'),
        'token' => (string) env('SCIKKU_APIHUB_TOKEN', ''),
        'cache_seconds' => (int) env('SCIKKU_APIHUB_CACHE_SECONDS', 300),
    ],

    /*
    | KKU Email API (same gateway used by faculty apps such as RICOH print requests).
    */
    'kku_mail' => [
        'token_url' => (string) env('KKU_MAIL_TOKEN_URL', 'https://api.kku.ac.th/v3/auth/token'),
        'send_url' => (string) env('KKU_MAIL_SEND_URL', 'https://api.kku.ac.th/v3/email/send'),
        'client_id' => (string) env('KKU_MAIL_CLIENT_ID', ''),
        'secret_key' => (string) env('KKU_MAIL_SECRET_KEY', ''),
        'from' => (string) env('KKU_MAIL_FROM', 'noreply@kku.ac.th'),
        'from_name' => (string) env('KKU_MAIL_FROM_NAME', 'SCi-Safety · คณะวิทยาศาสตร์'),
        'token_cache_seconds' => (int) env('KKU_MAIL_TOKEN_CACHE_SECONDS', 3000),
        /*
        | When set (e.g. during system testing), every workflow notice is delivered
        | to this address only. Message body still addresses the intended role.
        */
        'redirect_to' => strtolower(trim((string) env('KKU_MAIL_REDIRECT_TO', ''))),
    ],

    /*
    | Friendly labels for building.rep_build codes shown on the request form.
    */
    'building_labels' => [
        'SC.01' => 'อาคาร SC.01',
        'SC.02' => 'อาคาร SC.02',
        'SC.03' => 'อาคาร SC.03',
        'SC.04' => 'อาคาร SC.04',
        'SC.05' => 'อาคาร SC.05',
        'SC.06' => 'อาคาร SC.06',
        'SC.07' => 'อาคาร SC.07',
        'SC.08' => 'อาคาร SC.08',
        'วิทยวิภาส' => 'อาคารวิทยวิภาส',
    ],

];
