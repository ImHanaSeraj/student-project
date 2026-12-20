<?php

return [
    // Bootstrap account values come from untracked environment secrets.
    'email' => env('ADMIN_EMAIL'),
    'password' => env('ADMIN_PASSWORD'),
    'name' => env('ADMIN_NAME', 'مدیر سامانه'),
    'academic_group' => env('ADMIN_ACADEMIC_GROUP'),
];
