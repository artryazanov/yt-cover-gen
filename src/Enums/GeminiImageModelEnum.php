<?php

declare(strict_types=1);

namespace Artryazanov\YtCoverGen\Enums;

enum GeminiImageModelEnum: string
{
    case GEMINI_NANO_BANANA_3 = 'gemini-nano-banana-3';
    case GEMINI_NANO_BANANA_2_1 = 'gemini-nano-banana-2.1';
    case GEMINI_3_PRO_IMAGE = 'gemini-3-pro-image';
    case GEMINI_3_1_FLASH_IMAGE = 'gemini-3.1-flash-image';
}
