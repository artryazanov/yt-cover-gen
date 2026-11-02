<?php

use Artryazanov\YtCoverGen\Contracts\CoverGeneratorInterface;
use Artryazanov\YtCoverGen\Generators\GeminiCoverGenerator;
use Artryazanov\YtCoverGen\Integrations\Laravel\YtCoverGenServiceProvider;

beforeEach(function () {
    $this->baseConfig = [
        'output_path' => '/tmp',
        'drivers' => [
            'gemini' => [
                'api_key' => 'fake-gemini-key',
            ],
        ],
    ];
});

it('registers primary gemini driver and alias', function () {
    config(['yt-cover-gen' => $this->baseConfig]);
    $this->app->register(YtCoverGenServiceProvider::class);

    $generator = $this->app->make(CoverGeneratorInterface::class);
    $aliasedGenerator = $this->app->make(GeminiCoverGenerator::class);

    expect($generator)->toBeInstanceOf(GeminiCoverGenerator::class);
    expect($aliasedGenerator)->toBeInstanceOf(GeminiCoverGenerator::class);
});

it('resolves generator without TypeError even when api_key is null in config', function () {
    config([
        'yt-cover-gen' => [
            'output_path' => null,
            'drivers' => [
                'gemini' => [
                    'api_key' => null,
                ],
            ],
        ],
    ]);
    $this->app->register(YtCoverGenServiceProvider::class);

    $generator = $this->app->make(CoverGeneratorInterface::class);

    expect($generator)->toBeInstanceOf(GeminiCoverGenerator::class);
});
