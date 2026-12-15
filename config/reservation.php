<?php

$ubEmailDomains = array_values(array_filter(
    array_map(static fn (string $domain): string => strtolower(trim($domain)), explode(',', (string) env('UB_EMAIL_DOMAINS', ''))),
    static fn (string $domain): bool => $domain !== '',
));

if ($ubEmailDomains === []) {
    $ubEmailDomains = ['ubaguio.edu'];
}

return [
    // Reservations must be made at least this many days before the event (CPDO rule: two weeks).
    'lead_days' => 14,

    // Activities must end by this time (CPDO rule: 9:00 PM).
    'closing_time' => '21:00',

    // Students must cancel at least this many days before the reserved date (CPDO rule: three days).
    'cancellation_notice_days' => 3,

    'signature_disk' => env('RESERVATION_SIGNATURE_DISK', 'local'),

    'venue_image_disk' => env('VENUE_IMAGE_DISK', 'public'),

    // Comma-separated Google sign-in allowlist. Subdomains of each domain are accepted.
    // An unset or empty value defaults to the University of Baguio domain.
    'ub_email_domains' => $ubEmailDomains,

    // Also e-mail students when CPDO affects their reservation. Needs working mail settings in .env.
    'notify_by_email' => (bool) env('RESERVATION_NOTIFY_EMAIL', false),
];
