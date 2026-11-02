<?php

declare(strict_types=1);

namespace Artryazanov\YtCoverGen\Enums;

enum GeminiAspectRatioEnum: string
{
    case RATIO_1_1 = '1:1';
    case RATIO_1_4 = '1:4';
    case RATIO_1_8 = '1:8';
    case RATIO_2_3 = '2:3';
    case RATIO_3_2 = '3:2';
    case RATIO_3_4 = '3:4';
    case RATIO_4_1 = '4:1';
    case RATIO_4_3 = '4:3';
    case RATIO_4_5 = '4:5';
    case RATIO_5_4 = '5:4';
    case RATIO_8_1 = '8:1';
    case RATIO_9_16 = '9:16';
    case RATIO_16_9 = '16:9';
    case RATIO_21_9 = '21:9';
}
