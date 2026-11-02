<?php

declare(strict_types=1);

namespace Artryazanov\YtCoverGen;

use Artryazanov\YtCoverGen\Enums\GeminiAspectRatioEnum;
use Artryazanov\YtCoverGen\Enums\GeminiImageModelEnum;
use Artryazanov\YtCoverGen\Enums\GeminiResolutionEnum;
use Artryazanov\YtCoverGen\Enums\GeminiTextModelEnum;
use Artryazanov\YtCoverGen\Generators\GeminiCoverGenerator;
use Artryazanov\YtCoverGen\Support\ImageProcessor;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;

class CoverGeneratorFactory
{
    public static function createGemini(
        string $apiKey,
        ClientInterface $httpClient,
        RequestFactoryInterface $requestFactory,
        StreamFactoryInterface $streamFactory,
        ?string $outputPath = null,
        GeminiImageModelEnum|string|null $model = null,
        GeminiTextModelEnum|string|null $textModel = null,
        GeminiAspectRatioEnum|string|null $aspectRatio = null,
        GeminiResolutionEnum|string|null $resolution = null,
        ?LoggerInterface $logger = null
    ): GeminiCoverGenerator {
        $imageProcessor = new ImageProcessor;

        return new GeminiCoverGenerator(
            $imageProcessor,
            $outputPath ?? sys_get_temp_dir(),
            $model,
            $textModel,
            $httpClient,
            $requestFactory,
            $streamFactory,
            $apiKey,
            $aspectRatio,
            $resolution,
            $logger
        );
    }
}
