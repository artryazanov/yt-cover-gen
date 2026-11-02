<?php

declare(strict_types=1);

namespace Artryazanov\YtCoverGen\Enums;

enum GeminiResolutionEnum: string
{
    case RES_512 = '512';
    case RES_1K = '1K';
    case RES_2K = '2K';
    case RES_4K = '4K';
}
