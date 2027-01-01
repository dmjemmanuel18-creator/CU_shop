<?php

return [
    'student_email_domains' => array_values(array_filter(array_map(
        static fn (string $domain): string => strtolower(trim($domain)),
        explode(',', (string) env('CAMPUS_STUDENT_EMAIL_DOMAINS', 'stu.cu.edu.ng')),
    ))),

    'verification_token_ttl_hours' => (int) env('CAMPUS_VERIFICATION_TOKEN_TTL_HOURS', 24),

    'verification_validity_years' => max(1, (int) env('CAMPUS_VERIFICATION_VALIDITY_YEARS', 1)),

    'support_email' => env('SUPPORT_EMAIL'),
];
