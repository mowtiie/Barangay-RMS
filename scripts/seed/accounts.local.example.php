<?php
// Copy to accounts.local.php (git-ignored) to seed accounts that can receive login codes. Same shape as the defaults in
// seed-demo-data.php; list only what you want to replace. Keep the password null to get a random one.
return [
    'staff' => [
        ROLE_CHAIRMAN => ['Ramon', 'Villar', 'Castillo', 'demo.chairman', null, 'you@example.com', '09000000002'],
    ],
];
