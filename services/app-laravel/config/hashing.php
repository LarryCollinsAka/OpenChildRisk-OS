<?php

return [
    // The staging runtime cannot update users. Upgrade hashes during maintenance.
    'rehash_on_login' => env('APP_ENV') !== 'staging',
];
