<?php

declare(strict_types=1);

namespace Artryazanov\YtCoverGen\Enums;

enum GeminiTextModelEnum: string
{
    case GEMINI_4_CARBON = 'gemini-4-carbon';
    case GEMINI_4_ARGON = 'gemini-4-argon';
    case GEMINI_3_1_PRO_PREVIEW = 'gemini-3.1-pro-preview';
}
