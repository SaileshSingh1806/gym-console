<?php

return [
    'public' => env('WEBPUSH_PUBLIC_KEY'),
    'private' => env('WEBPUSH_PRIVATE_KEY'),
    'subject' => env('WEBPUSH_SUBJECT', env('APP_URL')),
];
