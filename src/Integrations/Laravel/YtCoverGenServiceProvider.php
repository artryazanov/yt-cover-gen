<?php

declare(strict_types=1);

namespace Artryazanov\YtCoverGen\Integrations\Laravel;

use Artryazanov\YtCoverGen\Contracts\CoverGeneratorInterface;
use Artryazanov\YtCoverGen\CoverGeneratorFactory;
use Artryazanov\YtCoverGen\Generators\GeminiCoverGenerator;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Illuminate\Support\ServiceProvider;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;

class YtCoverGenServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../../../config/yt-cover-gen.php' => config_path('yt-cover-gen.php'),
            ], 'yt-cover-gen-config');
        }
    }

    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__.'/../../../config/yt-cover-gen.php',
            'yt-cover-gen'
        );

        $this->app->bind(CoverGeneratorInterface::class, function ($app) {
            /** @var array<string, mixed> $config */
            $config = $app['config']['yt-cover-gen'] ?? [];
            $outputPath = isset($config['output_path']) && is_string($config['output_path'])
                ? $config['output_path']
                : storage_path('app/public/covers');

            /** @var array<string, mixed> $drivers */
            $drivers = is_array($config['drivers'] ?? null) ? $config['drivers'] : [];
            /** @var array<string, mixed> $geminiConfig */
            $geminiConfig = is_array($drivers['gemini'] ?? null) ? $drivers['gemini'] : [];

            $httpClient = $app->bound(ClientInterface::class) ? $app->make(ClientInterface::class) : new Client;
            $requestFactory = $app->bound(RequestFactoryInterface::class) ? $app->make(RequestFactoryInterface::class) : new HttpFactory;
            $streamFactory = $app->bound(StreamFactoryInterface::class) ? $app->make(StreamFactoryInterface::class) : new HttpFactory;
            $logger = $app->bound(LoggerInterface::class) ? $app->make(LoggerInterface::class) : null;

            return CoverGeneratorFactory::createGemini(
                isset($geminiConfig['api_key']) && is_scalar($geminiConfig['api_key']) ? (string) $geminiConfig['api_key'] : '',
                $httpClient,
                $requestFactory,
                $streamFactory,
                $outputPath,
                isset($geminiConfig['model']) && is_string($geminiConfig['model']) ? $geminiConfig['model'] : null,
                isset($geminiConfig['text_model']) && is_string($geminiConfig['text_model']) ? $geminiConfig['text_model'] : null,
                isset($geminiConfig['aspect_ratio']) && is_string($geminiConfig['aspect_ratio']) ? $geminiConfig['aspect_ratio'] : null,
                isset($geminiConfig['resolution']) && is_string($geminiConfig['resolution']) ? $geminiConfig['resolution'] : null,
                $logger
            );
        });

        $this->app->alias(CoverGeneratorInterface::class, GeminiCoverGenerator::class);
    }
}
