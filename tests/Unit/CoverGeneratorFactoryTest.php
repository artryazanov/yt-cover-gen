<?php

use Artryazanov\YtCoverGen\CoverGeneratorFactory;
use Artryazanov\YtCoverGen\Enums\GeminiAspectRatioEnum;
use Artryazanov\YtCoverGen\Enums\GeminiImageModelEnum;
use Artryazanov\YtCoverGen\Enums\GeminiResolutionEnum;
use Artryazanov\YtCoverGen\Enums\GeminiTextModelEnum;
use Artryazanov\YtCoverGen\Generators\GeminiCoverGenerator;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;

it('creates Gemini generator with default options', function () {
    $httpClient = Mockery::mock(ClientInterface::class);
    $requestFactory = Mockery::mock(RequestFactoryInterface::class);
    $streamFactory = Mockery::mock(StreamFactoryInterface::class);

    $generator = CoverGeneratorFactory::createGemini(
        'fake-key',
        $httpClient,
        $requestFactory,
        $streamFactory
    );

    expect($generator)->toBeInstanceOf(GeminiCoverGenerator::class);
});

it('creates Gemini generator accepting BackedEnum instances and logger', function () {
    $httpClient = Mockery::mock(ClientInterface::class);
    $requestFactory = Mockery::mock(RequestFactoryInterface::class);
    $streamFactory = Mockery::mock(StreamFactoryInterface::class);
    $logger = Mockery::mock(LoggerInterface::class);

    $generator = CoverGeneratorFactory::createGemini(
        'fake-key',
        $httpClient,
        $requestFactory,
        $streamFactory,
        sys_get_temp_dir(),
        GeminiImageModelEnum::GEMINI_NANO_BANANA_2_1,
        GeminiTextModelEnum::GEMINI_4_ARGON,
        GeminiAspectRatioEnum::RATIO_9_16,
        GeminiResolutionEnum::RES_2K,
        $logger
    );

    expect($generator)->toBeInstanceOf(GeminiCoverGenerator::class);
});
