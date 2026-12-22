<?php

$id = env('ADSENSE_PUBLISHER_ID', '');

return ['admin_email' => env('STUDIO_ADMIN_EMAIL'), 'admin_password' => env('STUDIO_ADMIN_PASSWORD'), 'publisher' => preg_match('/^pub-[0-9]{16}$/D', $id) ? $id : null];
