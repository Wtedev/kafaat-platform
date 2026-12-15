<?php

return [
    /*
    | The only accounts that can open the staff operations log (سجل العمليات).
    | Roles and permissions, admin included, do not open it.
    | Comma-separated in STAFF_OPERATIONS_VIEWERS.
    */
    'viewers' => array_values(array_filter(array_map(
        static fn (string $email): string => strtolower(trim($email)),
        explode(',', (string) env('STAFF_OPERATIONS_VIEWERS', 'lamaalmushyqih@gmail.com')),
    ))),
];
