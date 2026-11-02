<?php

declare(strict_types=1);

return [
    'output_path' => storage_path('app/public/covers'),

    'drivers' => [
        'gemini' => [
            'api_key' => env('GEMINI_API_KEY'),
            'model' => env('YT_COVER_GEN_GEMINI_MODEL'), // e.g. 'gemini-nano-banana-2.1'
            'text_model' => env('YT_COVER_GEN_GEMINI_TEXT_MODEL'), // e.g. 'gemini-4-argon'
            'aspect_ratio' => env('YT_COVER_GEN_GEMINI_ASPECT_RATIO'), // e.g. '16:9'
            'resolution' => env('YT_COVER_GEN_GEMINI_RESOLUTION'), // e.g. '1K'
        ],
    ],
];
