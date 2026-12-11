<?php

declare(strict_types=1);

return [
    'preview' => [
        'secret' => env('IDENTITY_DEV_PREVIEW_SECRET'),
        'host' => env('IDENTITY_DEV_PREVIEW_HOST'),
    ],
];
