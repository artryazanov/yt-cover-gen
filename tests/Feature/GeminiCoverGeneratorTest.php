<?php

use Artryazanov\YtCoverGen\Exceptions\GeminiResponseException;
use Artryazanov\YtCoverGen\Generators\GeminiCoverGenerator;
use Artryazanov\YtCoverGen\Support\ImageProcessor;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Log\LoggerInterface;

beforeEach(function () {
    $this->httpClient = Mockery::mock(ClientInterface::class);
    $this->requestFactory = Mockery::mock(RequestFactoryInterface::class);
    $this->streamFactory = Mockery::mock(StreamFactoryInterface::class);
    $this->imageProcessor = new ImageProcessor;

    $this->tempDir = sys_get_temp_dir().'/yt_cover_gen_tests_gemini_'.uniqid();
    mkdir($this->tempDir);

    $this->dummyImage = $this->tempDir.'/input.jpg';
    $img = imagecreatetruecolor(50, 50);
    imagejpeg($img, $this->dummyImage);
    unset($img);

    $validationJsonResponse = json_encode([
        'candidates' => [
            [
                'content' => [
                    'parts' => [
                        ['text' => '{"is_valid": true, "remarks": ""}'],
                    ],
                ],
            ],
        ],
    ]);
    $validationResponseBody = Mockery::mock(StreamInterface::class);
    $validationResponseBody->shouldReceive('getContents')->andReturn($validationJsonResponse);
    $this->validationResponse = Mockery::mock(ResponseInterface::class);
    $this->validationResponse->shouldReceive('getStatusCode')->andReturn(200);
    $this->validationResponse->shouldReceive('getBody')->andReturn($validationResponseBody);
});

afterEach(function () {
    if (is_dir($this->tempDir.'/logos')) {
        $logoFiles = glob($this->tempDir.'/logos/*');
        if (is_array($logoFiles)) {
            array_map('unlink', $logoFiles);
        }
        rmdir($this->tempDir.'/logos');
    }
    $files = glob($this->tempDir.'/*');
    if (is_array($files)) {
        foreach ($files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }
    if (is_dir($this->tempDir)) {
        rmdir($this->tempDir);
    }
});

it('throws exception if image missing', function () {
    $generator = new GeminiCoverGenerator(
        $this->imageProcessor,
        $this->tempDir,
        null,
        null,
        $this->httpClient,
        $this->requestFactory,
        $this->streamFactory,
        'key'
    );
    $generator->generate('missing.jpg', 'G', 'D');
})->throws(RuntimeException::class, 'Image file not found');

it('generates cover using Gemini Beta API with x-goog-api-key header', function () {
    $generator = new GeminiCoverGenerator(
        $this->imageProcessor,
        $this->tempDir,
        null, // defaults to gemini-nano-banana-2.1
        null, // defaults to gemini-4-argon
        $this->httpClient,
        $this->requestFactory,
        $this->streamFactory,
        'test-api-key'
    );

    $request = Mockery::mock(RequestInterface::class);
    $request->shouldReceive('withHeader')->with('Content-Type', 'application/json')->andReturnSelf();
    $request->shouldReceive('withHeader')->with('x-goog-api-key', 'test-api-key')->andReturnSelf();
    $request->shouldReceive('withBody')->andReturnSelf();

    $this->requestFactory->shouldReceive('createRequest')
        ->with('POST', 'https://generativelanguage.googleapis.com/v1beta/models/gemini-4-argon:generateContent')
        ->twice()
        ->andReturn($request);

    $this->requestFactory->shouldReceive('createRequest')
        ->with('POST', 'https://generativelanguage.googleapis.com/v1beta/models/gemini-nano-banana-2.1:generateContent')
        ->once()
        ->andReturn($request);

    $this->streamFactory->shouldReceive('createStream')->andReturn(Mockery::mock(StreamInterface::class));

    $img = imagecreatetruecolor(10, 10);
    ob_start();
    imagejpeg($img);
    $realImageData = ob_get_clean();
    unset($img);
    $b64 = base64_encode($realImageData);

    $jsonResponse = json_encode([
        'candidates' => [
            [
                'content' => [
                    'parts' => [
                        [
                            'inlineData' => [
                                'mime_type' => 'image/jpeg',
                                'data' => $b64,
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ]);

    $responseBody = Mockery::mock(StreamInterface::class);
    $responseBody->shouldReceive('getContents')->andReturn($jsonResponse);

    $response = Mockery::mock(ResponseInterface::class);
    $response->shouldReceive('getStatusCode')->andReturn(200);
    $response->shouldReceive('getBody')->andReturn($responseBody);

    $textJsonResponse = json_encode([
        'candidates' => [
            [
                'content' => [
                    'parts' => [
                        ['text' => 'This is a very long description'],
                    ],
                ],
            ],
        ],
    ]);

    $textResponseBody = Mockery::mock(StreamInterface::class);
    $textResponseBody->shouldReceive('getContents')->andReturn($textJsonResponse);

    $textResponse = Mockery::mock(ResponseInterface::class);
    $textResponse->shouldReceive('getStatusCode')->andReturn(200);
    $textResponse->shouldReceive('getBody')->andReturn($textResponseBody);

    $this->httpClient->shouldReceive('sendRequest')
        ->times(3)
        ->andReturn($textResponse, $response, $this->validationResponse);

    $path = $generator->generate($this->dummyImage, 'GameName', 'This is a very long description');

    expect(file_exists($path))->toBeTrue();
});

it('generates cover using Gemini Beta API and includes 360 badge prompt when requested', function () {
    $generator = new GeminiCoverGenerator(
        $this->imageProcessor,
        $this->tempDir,
        'gemini-3.1-flash-image',
        'gemini-3.1-pro-preview',
        $this->httpClient,
        $this->requestFactory,
        $this->streamFactory,
        'test-api-key'
    );

    $request = Mockery::mock(RequestInterface::class);
    $request->shouldReceive('withHeader')->with('Content-Type', 'application/json')->andReturnSelf();
    $request->shouldReceive('withHeader')->with('x-goog-api-key', 'test-api-key')->andReturnSelf();
    $request->shouldReceive('withBody')->andReturnSelf();

    $this->requestFactory->shouldReceive('createRequest')
        ->with('POST', Mockery::pattern('/gemini-.+:generateContent$/'))
        ->andReturn($request);

    $this->streamFactory->shouldReceive('createStream')->andReturn(Mockery::mock(StreamInterface::class));

    $img = imagecreatetruecolor(10, 10);
    ob_start();
    imagejpeg($img);
    $realImageData = ob_get_clean();
    unset($img);
    $b64 = base64_encode($realImageData);

    $jsonResponse = json_encode([
        'candidates' => [
            [
                'content' => [
                    'parts' => [
                        [
                            'inlineData' => [
                                'mime_type' => 'image/jpeg',
                                'data' => $b64,
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ]);

    $responseBody = Mockery::mock(StreamInterface::class);
    $responseBody->shouldReceive('getContents')->andReturn($jsonResponse);

    $response = Mockery::mock(ResponseInterface::class);
    $response->shouldReceive('getStatusCode')->andReturn(200);
    $response->shouldReceive('getBody')->andReturn($responseBody);

    $textJsonResponse = json_encode([
        'candidates' => [
            [
                'content' => [
                    'parts' => [
                        ['text' => 'Awesome 360 video with a lot of words'],
                    ],
                ],
            ],
        ],
    ]);

    $textResponseBody = Mockery::mock(StreamInterface::class);
    $textResponseBody->shouldReceive('getContents')->andReturn($textJsonResponse);

    $textResponse = Mockery::mock(ResponseInterface::class);
    $textResponse->shouldReceive('getStatusCode')->andReturn(200);
    $textResponse->shouldReceive('getBody')->andReturn($textResponseBody);

    $this->httpClient->shouldReceive('sendRequest')
        ->times(3)
        ->andReturn($textResponse, $response, $this->validationResponse);

    $path = $generator->generate($this->dummyImage, 'GameName', 'Awesome 360 video with a lot of words');

    expect(file_exists($path))->toBeTrue();
});

it('throws exception if client or api key is missing', function () {
    $generator = new GeminiCoverGenerator(
        $this->imageProcessor,
        $this->tempDir,
        null,
        null,
        null,
        $this->requestFactory,
        $this->streamFactory,
        null
    );
    $generator->generate($this->dummyImage, 'G', 'D');
})->throws(RuntimeException::class, 'PSR Client and API Key required for Gemini models.');

it('generates cover using Gemini Beta API with game cover reference', function () {
    $generator = new GeminiCoverGenerator(
        $this->imageProcessor,
        $this->tempDir,
        null,
        null,
        $this->httpClient,
        $this->requestFactory,
        $this->streamFactory,
        'test-api-key'
    );

    $gameCoverPath = $this->tempDir.'/game_cover.png';
    $img = imagecreatetruecolor(20, 20);
    imagepng($img, $gameCoverPath);
    unset($img);

    $request = Mockery::mock(RequestInterface::class);
    $request->shouldReceive('withHeader')->with('Content-Type', 'application/json')->andReturnSelf();
    $request->shouldReceive('withHeader')->with('x-goog-api-key', 'test-api-key')->andReturnSelf();
    $request->shouldReceive('withBody')->andReturnSelf();

    $this->requestFactory->shouldReceive('createRequest')
        ->with('POST', Mockery::pattern('/gemini-.+:generateContent$/'))
        ->andReturn($request);

    $this->streamFactory->shouldReceive('createStream')->andReturn(Mockery::mock(StreamInterface::class));

    $img = imagecreatetruecolor(10, 10);
    ob_start();
    imagejpeg($img);
    $realImageData = ob_get_clean();
    unset($img);
    $b64 = base64_encode($realImageData);

    $jsonResponse = json_encode([
        'candidates' => [
            [
                'content' => [
                    'parts' => [
                        [
                            'inlineData' => [
                                'mime_type' => 'image/jpeg',
                                'data' => $b64,
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ]);

    $responseBody = Mockery::mock(StreamInterface::class);
    $responseBody->shouldReceive('getContents')->andReturn($jsonResponse);

    $response = Mockery::mock(ResponseInterface::class);
    $response->shouldReceive('getStatusCode')->andReturn(200);
    $response->shouldReceive('getBody')->andReturn($responseBody);

    $textJsonResponse = json_encode([
        'candidates' => [
            [
                'content' => [
                    'parts' => [
                        ['text' => 'This is a very long description'],
                    ],
                ],
            ],
        ],
    ]);

    $textResponseBody = Mockery::mock(StreamInterface::class);
    $textResponseBody->shouldReceive('getContents')->andReturn($textJsonResponse);

    $textResponse = Mockery::mock(ResponseInterface::class);
    $textResponse->shouldReceive('getStatusCode')->andReturn(200);
    $textResponse->shouldReceive('getBody')->andReturn($textResponseBody);

    $this->httpClient->shouldReceive('sendRequest')
        ->times(4)
        ->andReturn($textResponse, $response, $response, $this->validationResponse);

    $path = $generator->generate($this->dummyImage, 'GameName', 'This is a very long description', $gameCoverPath);

    expect(file_exists($path))->toBeTrue();
});

it('handles gif and webp extensions and handles clickbait error', function () {
    $generator = new GeminiCoverGenerator(
        $this->imageProcessor,
        $this->tempDir,
        null,
        null,
        $this->httpClient,
        $this->requestFactory,
        $this->streamFactory,
        'test-api-key'
    );

    $gifImage = $this->tempDir.'/input.gif';
    $img = imagecreatetruecolor(10, 10);
    imagegif($img, $gifImage);

    $webpCover = $this->tempDir.'/cover.webp';
    file_put_contents($webpCover, 'fake webp');

    $request = Mockery::mock(RequestInterface::class);
    $request->shouldReceive('withHeader')->andReturnSelf();
    $request->shouldReceive('withBody')->andReturnSelf();

    $this->requestFactory->shouldReceive('createRequest')->andReturn($request);
    $this->streamFactory->shouldReceive('createStream')->andReturn(Mockery::mock(StreamInterface::class));

    ob_start();
    imagejpeg($img);
    $realImageData = ob_get_clean();
    unset($img);
    $b64 = base64_encode($realImageData);

    $jsonResponse = json_encode([
        'candidates' => [
            [
                'content' => [
                    'parts' => [
                        [
                            'inlineData' => [
                                'mime_type' => 'image/jpeg',
                                'data' => $b64,
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ]);

    $responseBody = Mockery::mock(StreamInterface::class);
    $responseBody->shouldReceive('getContents')->andReturn($jsonResponse);

    $response = Mockery::mock(ResponseInterface::class);
    $response->shouldReceive('getStatusCode')->andReturn(200);
    $response->shouldReceive('getBody')->andReturn($responseBody);

    // Text response mock - FAILS (500)
    $textResponse = Mockery::mock(ResponseInterface::class);
    $textResponse->shouldReceive('getStatusCode')->andReturn(500);

    $this->httpClient->shouldReceive('sendRequest')
        ->times(4)
        ->andReturn($textResponse, $response, $response, $this->validationResponse);

    $path = $generator->generate($gifImage, 'GameName', 'This is a very long description', $webpCover);

    expect(file_exists($path))->toBeTrue();
});

it('retries generation when validation fails and deletes rejected file', function () {
    $generator = new GeminiCoverGenerator($this->imageProcessor, $this->tempDir, null, null, $this->httpClient, $this->requestFactory, $this->streamFactory, 'test-api-key');
    $request = Mockery::mock(RequestInterface::class);
    $request->shouldReceive('withHeader')->andReturnSelf();
    $request->shouldReceive('withBody')->andReturnSelf();
    $this->requestFactory->shouldReceive('createRequest')->andReturn($request);
    $this->streamFactory->shouldReceive('createStream')->andReturn(Mockery::mock(StreamInterface::class));

    $img = imagecreatetruecolor(10, 10);
    ob_start();
    imagejpeg($img);
    $b64 = base64_encode(ob_get_clean());
    unset($img);
    $jsonResponse = json_encode(['candidates' => [['content' => ['parts' => [['inlineData' => ['mime_type' => 'image/jpeg', 'data' => $b64]]]]]]]);
    $responseBody = Mockery::mock(StreamInterface::class);
    $responseBody->shouldReceive('getContents')->andReturn($jsonResponse);
    $response = Mockery::mock(ResponseInterface::class);
    $response->shouldReceive('getStatusCode')->andReturn(200);
    $response->shouldReceive('getBody')->andReturn($responseBody);

    $textJsonResponse = json_encode(['candidates' => [['content' => ['parts' => [['text' => 'Long title']]]]]]);
    $textResponseBody = Mockery::mock(StreamInterface::class);
    $textResponseBody->shouldReceive('getContents')->andReturn($textJsonResponse);
    $textResponse = Mockery::mock(ResponseInterface::class);
    $textResponse->shouldReceive('getStatusCode')->andReturn(200);
    $textResponse->shouldReceive('getBody')->andReturn($textResponseBody);

    $valFailJson = json_encode(['candidates' => [['content' => ['parts' => [['text' => '{"is_valid": false, "remarks": "Fix it"}']]]]]]);
    $valFailBody = Mockery::mock(StreamInterface::class);
    $valFailBody->shouldReceive('getContents')->andReturn($valFailJson);
    $valFail = Mockery::mock(ResponseInterface::class);
    $valFail->shouldReceive('getStatusCode')->andReturn(200);
    $valFail->shouldReceive('getBody')->andReturn($valFailBody);

    $this->httpClient->shouldReceive('sendRequest')
        ->times(5)
        ->andReturn($textResponse, $response, $valFail, $response, $this->validationResponse);

    $path = $generator->generate($this->dummyImage, 'GameName', 'This is a very long description that triggers title generation');
    expect(file_exists($path))->toBeTrue();

    // Only input.jpg and the final valid cover should exist in tempDir
    $generatedFiles = glob($this->tempDir.'/gemini_beta_*.jpg');
    expect($generatedFiles)->toHaveCount(1);
});

it('skips thinking parts and parses markdown-fenced validation JSON', function () {
    $generator = new GeminiCoverGenerator($this->imageProcessor, $this->tempDir, null, null, $this->httpClient, $this->requestFactory, $this->streamFactory, 'test-api-key');
    $request = Mockery::mock(RequestInterface::class);
    $request->shouldReceive('withHeader')->andReturnSelf();
    $request->shouldReceive('withBody')->andReturnSelf();
    $this->requestFactory->shouldReceive('createRequest')->andReturn($request);
    $this->streamFactory->shouldReceive('createStream')->andReturn(Mockery::mock(StreamInterface::class));

    $img = imagecreatetruecolor(10, 10);
    ob_start();
    imagejpeg($img);
    $b64 = base64_encode(ob_get_clean());
    unset($img);

    $imageResponseWithThought = json_encode([
        'candidates' => [
            [
                'content' => [
                    'parts' => [
                        ['thought' => true, 'text' => 'Thinking about composition...'],
                        ['inline_data' => ['mime_type' => 'image/jpeg', 'data' => $b64]],
                    ],
                ],
            ],
        ],
    ]);
    $responseBody = Mockery::mock(StreamInterface::class);
    $responseBody->shouldReceive('getContents')->andReturn($imageResponseWithThought);
    $response = Mockery::mock(ResponseInterface::class);
    $response->shouldReceive('getStatusCode')->andReturn(200);
    $response->shouldReceive('getBody')->andReturn($responseBody);

    $valFailMarkdownJson = json_encode([
        'candidates' => [
            [
                'content' => [
                    'parts' => [
                        ['thought' => true, 'text' => 'Checking spelling...'],
                        ['text' => "```json\n{\"is_valid\": false, \"remarks\": \"Fix typo\"}\n```"],
                    ],
                ],
            ],
        ],
    ]);
    $valFailBody = Mockery::mock(StreamInterface::class);
    $valFailBody->shouldReceive('getContents')->andReturn($valFailMarkdownJson);
    $valFail = Mockery::mock(ResponseInterface::class);
    $valFail->shouldReceive('getStatusCode')->andReturn(200);
    $valFail->shouldReceive('getBody')->andReturn($valFailBody);

    $this->httpClient->shouldReceive('sendRequest')
        ->times(4)
        ->andReturn($response, $valFail, $response, $this->validationResponse);

    $path = $generator->generate($this->dummyImage, 'GameName', 'Short title');
    expect(file_exists($path))->toBeTrue();
});

it('handles missing game cover gracefully without adding second image instruction to prompt', function () {
    $generator = new GeminiCoverGenerator($this->imageProcessor, $this->tempDir, null, null, $this->httpClient, $this->requestFactory, $this->streamFactory, 'key');

    $request = Mockery::mock(RequestInterface::class);
    $request->shouldReceive('withHeader')->andReturnSelf();
    $request->shouldReceive('withBody')->andReturnSelf();
    $this->requestFactory->shouldReceive('createRequest')->andReturn($request);

    $capturedBodies = [];
    $this->streamFactory->shouldReceive('createStream')
        ->andReturnUsing(function (string $content) use (&$capturedBodies) {
            $capturedBodies[] = $content;

            return Mockery::mock(StreamInterface::class);
        });

    $img = imagecreatetruecolor(10, 10);
    ob_start();
    imagejpeg($img);
    $b64 = base64_encode(ob_get_clean());
    unset($img);
    $jsonResponse = json_encode(['candidates' => [['content' => ['parts' => [['inlineData' => ['mime_type' => 'image/jpeg', 'data' => $b64]]]]]]]);
    $responseBody = Mockery::mock(StreamInterface::class);
    $responseBody->shouldReceive('getContents')->andReturn($jsonResponse);
    $response = Mockery::mock(ResponseInterface::class);
    $response->shouldReceive('getStatusCode')->andReturn(200);
    $response->shouldReceive('getBody')->andReturn($responseBody);

    $this->httpClient->shouldReceive('sendRequest')->andReturn($response, $this->validationResponse);

    $path = $generator->generate($this->dummyImage, 'G', 'D', '/path/to/missing/cover.png');
    expect(file_exists($path))->toBeTrue();
    expect($capturedBodies[0])->not->toContain('I have provided a second image');
});

it('uses cached game cover logo if it exists', function () {
    $generator = new GeminiCoverGenerator($this->imageProcessor, $this->tempDir, null, null, $this->httpClient, $this->requestFactory, $this->streamFactory, 'key');

    $request = Mockery::mock(RequestInterface::class);
    $request->shouldReceive('withHeader')->andReturnSelf();
    $request->shouldReceive('withBody')->andReturnSelf();
    $this->requestFactory->shouldReceive('createRequest')->andReturn($request);
    $this->streamFactory->shouldReceive('createStream')->andReturn(Mockery::mock(StreamInterface::class));

    $img = imagecreatetruecolor(10, 10);
    ob_start();
    imagejpeg($img);
    $b64 = base64_encode(ob_get_clean());
    unset($img);
    $jsonResponse = json_encode(['candidates' => [['content' => ['parts' => [['inlineData' => ['mime_type' => 'image/jpeg', 'data' => $b64]]]]]]]);
    $responseBody = Mockery::mock(StreamInterface::class);
    $responseBody->shouldReceive('getContents')->andReturn($jsonResponse);
    $response = Mockery::mock(ResponseInterface::class);
    $response->shouldReceive('getStatusCode')->andReturn(200);
    $response->shouldReceive('getBody')->andReturn($responseBody);

    $this->httpClient->shouldReceive('sendRequest')->andReturn($response, $response, $this->validationResponse, $response, $this->validationResponse);

    $gameCoverPath = $this->tempDir.'/game_cover_cache.png';
    $img2 = imagecreatetruecolor(20, 20);
    imagepng($img2, $gameCoverPath);
    unset($img2);

    $path1 = $generator->generate($this->dummyImage, 'G', 'D', $gameCoverPath);
    $path2 = $generator->generate($this->dummyImage, 'G', 'D', $gameCoverPath);
    expect(file_exists($path1))->toBeTrue();
    expect(file_exists($path2))->toBeTrue();
});

it('returns generated image even if validation fails 3 times', function () {
    $generator = new GeminiCoverGenerator($this->imageProcessor, $this->tempDir, null, null, $this->httpClient, $this->requestFactory, $this->streamFactory, 'key');
    $request = Mockery::mock(RequestInterface::class);
    $request->shouldReceive('withHeader')->andReturnSelf();
    $request->shouldReceive('withBody')->andReturnSelf();
    $this->requestFactory->shouldReceive('createRequest')->andReturn($request);
    $this->streamFactory->shouldReceive('createStream')->andReturn(Mockery::mock(StreamInterface::class));

    $img = imagecreatetruecolor(10, 10);
    ob_start();
    imagejpeg($img);
    $b64 = base64_encode(ob_get_clean());
    unset($img);
    $jsonResponse = json_encode(['candidates' => [['content' => ['parts' => [['inlineData' => ['mime_type' => 'image/jpeg', 'data' => $b64]]]]]]]);
    $responseBody = Mockery::mock(StreamInterface::class);
    $responseBody->shouldReceive('getContents')->andReturn($jsonResponse);
    $response = Mockery::mock(ResponseInterface::class);
    $response->shouldReceive('getStatusCode')->andReturn(200);
    $response->shouldReceive('getBody')->andReturn($responseBody);

    $valFailJson = json_encode(['candidates' => [['content' => ['parts' => [['text' => '{"is_valid": false, "remarks": "Fix it"}']]]]]]);
    $valFailBody = Mockery::mock(StreamInterface::class);
    $valFailBody->shouldReceive('getContents')->andReturn($valFailJson);
    $valFail = Mockery::mock(ResponseInterface::class);
    $valFail->shouldReceive('getStatusCode')->andReturn(200);
    $valFail->shouldReceive('getBody')->andReturn($valFailBody);

    $this->httpClient->shouldReceive('sendRequest')
        ->times(6)
        ->andReturn($response, $valFail, $response, $valFail, $response, $valFail);

    $path = $generator->generate($this->dummyImage, 'G', 'D');
    expect(file_exists($path))->toBeTrue();
});

it('throws exception on Gemini API error', function () {
    $generator = new GeminiCoverGenerator($this->imageProcessor, $this->tempDir, null, null, $this->httpClient, $this->requestFactory, $this->streamFactory, 'key');
    $request = Mockery::mock(RequestInterface::class);
    $request->shouldReceive('withHeader')->andReturnSelf();
    $request->shouldReceive('withBody')->andReturnSelf();
    $this->requestFactory->shouldReceive('createRequest')->andReturn($request);
    $this->streamFactory->shouldReceive('createStream')->andReturn(Mockery::mock(StreamInterface::class));

    $responseBody = Mockery::mock(StreamInterface::class);
    $responseBody->shouldReceive('getContents')->andReturn('Internal Server Error');
    $response = Mockery::mock(ResponseInterface::class);
    $response->shouldReceive('getStatusCode')->andReturn(500);
    $response->shouldReceive('getBody')->andReturn($responseBody);

    $this->httpClient->shouldReceive('sendRequest')->once()->andReturn($response);

    $generator->generate($this->dummyImage, 'G', 'D');
})->throws(GeminiResponseException::class, 'Gemini API Error: Internal Server Error');

it('wraps PSR-18 ClientExceptionInterface into GeminiResponseException', function () {
    $generator = new GeminiCoverGenerator($this->imageProcessor, $this->tempDir, null, null, $this->httpClient, $this->requestFactory, $this->streamFactory, 'key');
    $request = Mockery::mock(RequestInterface::class);
    $request->shouldReceive('withHeader')->andReturnSelf();
    $request->shouldReceive('withBody')->andReturnSelf();
    $this->requestFactory->shouldReceive('createRequest')->andReturn($request);
    $this->streamFactory->shouldReceive('createStream')->andReturn(Mockery::mock(StreamInterface::class));

    $clientException = new class('Connection timed out') extends Exception implements ClientExceptionInterface {};
    $this->httpClient->shouldReceive('sendRequest')->once()->andThrow($clientException);

    $generator->generate($this->dummyImage, 'G', 'D');
})->throws(GeminiResponseException::class, 'Gemini HTTP Client Error: Connection timed out');

it('throws exception when requestFactory or streamFactory is missing', function () {
    $generator = new GeminiCoverGenerator(
        $this->imageProcessor,
        $this->tempDir,
        null,
        null,
        $this->httpClient,
        null,
        null,
        'key'
    );

    $generator->generate($this->dummyImage, 'G', 'D');
})->throws(RuntimeException::class, 'PSR RequestFactory and StreamFactory required for Gemini models.');

it('throws exception when no image is found in Gemini response', function () {
    $generator = new GeminiCoverGenerator($this->imageProcessor, $this->tempDir, null, null, $this->httpClient, $this->requestFactory, $this->streamFactory, 'key');
    $request = Mockery::mock(RequestInterface::class);
    $request->shouldReceive('withHeader')->andReturnSelf();
    $request->shouldReceive('withBody')->andReturnSelf();
    $this->requestFactory->shouldReceive('createRequest')->andReturn($request);
    $this->streamFactory->shouldReceive('createStream')->andReturn(Mockery::mock(StreamInterface::class));

    $responseBody = Mockery::mock(StreamInterface::class);
    $responseBody->shouldReceive('getContents')->andReturn(json_encode(['candidates' => [['content' => ['parts' => [['text' => 'only text']]]]]]));
    $response = Mockery::mock(ResponseInterface::class);
    $response->shouldReceive('getStatusCode')->andReturn(200);
    $response->shouldReceive('getBody')->andReturn($responseBody);

    $this->httpClient->shouldReceive('sendRequest')->once()->andReturn($response);

    $generator->generate($this->dummyImage, 'G', 'D');
})->throws(GeminiResponseException::class, 'No image found in Gemini Beta response');

it('throws exception on logo extraction API error or missing image', function () {
    $generator = new GeminiCoverGenerator($this->imageProcessor, $this->tempDir, null, null, $this->httpClient, $this->requestFactory, $this->streamFactory, 'key');
    $request = Mockery::mock(RequestInterface::class);
    $request->shouldReceive('withHeader')->andReturnSelf();
    $request->shouldReceive('withBody')->andReturnSelf();
    $this->requestFactory->shouldReceive('createRequest')->andReturn($request);
    $this->streamFactory->shouldReceive('createStream')->andReturn(Mockery::mock(StreamInterface::class));

    $gameCoverPath = $this->tempDir.'/logo_error.png';
    $img = imagecreatetruecolor(10, 10);
    imagepng($img, $gameCoverPath);
    unset($img);

    $responseBody = Mockery::mock(StreamInterface::class);
    $responseBody->shouldReceive('getContents')->andReturn('Bad Gateway');
    $response = Mockery::mock(ResponseInterface::class);
    $response->shouldReceive('getStatusCode')->andReturn(502);
    $response->shouldReceive('getBody')->andReturn($responseBody);

    $this->httpClient->shouldReceive('sendRequest')->once()->andReturn($response);

    $generator->generate($this->dummyImage, 'G', 'D', $gameCoverPath);
})->throws(GeminiResponseException::class, 'Gemini API Error (Logo Extraction): Bad Gateway');

it('handles network and HTTP errors gracefully in short title and validation steps', function () {
    $generator = new GeminiCoverGenerator($this->imageProcessor, $this->tempDir, null, null, $this->httpClient, $this->requestFactory, $this->streamFactory, 'key');
    $request = Mockery::mock(RequestInterface::class);
    $request->shouldReceive('withHeader')->andReturnSelf();
    $request->shouldReceive('withBody')->andReturnSelf();
    $this->requestFactory->shouldReceive('createRequest')->andReturn($request);
    $this->streamFactory->shouldReceive('createStream')->andReturn(Mockery::mock(StreamInterface::class));

    $img = imagecreatetruecolor(10, 10);
    ob_start();
    imagejpeg($img);
    $b64 = base64_encode(ob_get_clean());
    unset($img);
    $jsonResponse = json_encode(['candidates' => [['content' => ['parts' => [['inlineData' => ['mime_type' => 'image/jpeg', 'data' => $b64]]]]]]]);
    $responseBody = Mockery::mock(StreamInterface::class);
    $responseBody->shouldReceive('getContents')->andReturn($jsonResponse);
    $imageResponse = Mockery::mock(ResponseInterface::class);
    $imageResponse->shouldReceive('getStatusCode')->andReturn(200);
    $imageResponse->shouldReceive('getBody')->andReturn($responseBody);

    $valErrorResponse = Mockery::mock(ResponseInterface::class);
    $valErrorResponse->shouldReceive('getStatusCode')->andReturn(500);

    $clientException = new class('Network glitch') extends Exception implements ClientExceptionInterface {};

    $this->httpClient->shouldReceive('sendRequest')
        ->once()
        ->andThrow($clientException);

    $this->httpClient->shouldReceive('sendRequest')
        ->twice()
        ->andReturn($imageResponse, $valErrorResponse);

    $path = $generator->generate($this->dummyImage, 'G', 'A very long description with more than five words');
    expect(file_exists($path))->toBeTrue();
});

it('throws exception when logo extraction response contains no image', function () {
    $generator = new GeminiCoverGenerator($this->imageProcessor, $this->tempDir, null, null, $this->httpClient, $this->requestFactory, $this->streamFactory, 'key');
    $request = Mockery::mock(RequestInterface::class);
    $request->shouldReceive('withHeader')->andReturnSelf();
    $request->shouldReceive('withBody')->andReturnSelf();
    $this->requestFactory->shouldReceive('createRequest')->andReturn($request);
    $this->streamFactory->shouldReceive('createStream')->andReturn(Mockery::mock(StreamInterface::class));

    $gameCoverPath = $this->tempDir.'/logo_empty.png';
    $img = imagecreatetruecolor(10, 10);
    imagepng($img, $gameCoverPath);
    unset($img);

    $responseBody = Mockery::mock(StreamInterface::class);
    $responseBody->shouldReceive('getContents')->andReturn(json_encode(['candidates' => [['content' => ['parts' => [['inlineData' => 'invalid']]]]]]));
    $response = Mockery::mock(ResponseInterface::class);
    $response->shouldReceive('getStatusCode')->andReturn(200);
    $response->shouldReceive('getBody')->andReturn($responseBody);

    $this->httpClient->shouldReceive('sendRequest')->once()->andReturn($response);

    $generator->generate($this->dummyImage, 'G', 'D', $gameCoverPath);
})->throws(GeminiResponseException::class, 'No image found in Gemini Beta response during logo extraction');

it('handles validation network exception and invalid JSON response and logs warnings via PSR-3 logger', function () {
    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('warning')->atLeast()->once();

    $_ENV['YT_COVER_GEN_GEMINI_ASPECT_RATIO'] = '1:1';
    $_ENV['YT_COVER_GEN_GEMINI_RESOLUTION'] = '2K';

    $generator = new GeminiCoverGenerator(
        $this->imageProcessor,
        $this->tempDir,
        null,
        null,
        $this->httpClient,
        $this->requestFactory,
        $this->streamFactory,
        'key',
        null,
        null,
        $logger
    );

    unset($_ENV['YT_COVER_GEN_GEMINI_ASPECT_RATIO'], $_ENV['YT_COVER_GEN_GEMINI_RESOLUTION']);

    $request = Mockery::mock(RequestInterface::class);
    $request->shouldReceive('withHeader')->andReturnSelf();
    $request->shouldReceive('withBody')->andReturnSelf();
    $this->requestFactory->shouldReceive('createRequest')->andReturn($request);
    $this->streamFactory->shouldReceive('createStream')->andReturn(Mockery::mock(StreamInterface::class));

    $img = imagecreatetruecolor(20, 20);
    ob_start();
    imagejpeg($img);
    $b64 = base64_encode(ob_get_clean());
    unset($img);
    $jsonResponse = json_encode(['candidates' => [['content' => ['parts' => [['inlineData' => ['mime_type' => 'image/jpeg', 'data' => $b64]]]]]]]);
    $responseBody1 = Mockery::mock(StreamInterface::class);
    $responseBody1->shouldReceive('getContents')->andReturn($jsonResponse);
    $imageResponse1 = Mockery::mock(ResponseInterface::class);
    $imageResponse1->shouldReceive('getStatusCode')->andReturn(200);
    $imageResponse1->shouldReceive('getBody')->andReturn($responseBody1);

    $clientException = new class('Validation timeout') extends Exception implements ClientExceptionInterface {};

    // First generate() call: validation throws ClientExceptionInterface -> falls back to valid
    $this->httpClient->shouldReceive('sendRequest')
        ->once()
        ->andReturn($imageResponse1);
    $this->httpClient->shouldReceive('sendRequest')
        ->once()
        ->andThrow($clientException);

    $path1 = $generator->generate($this->dummyImage, 'G', 'Short', '/non/existent/cover.png');
    expect(file_exists($path1))->toBeTrue();

    // Second generate() call: validation returns malformed JSON -> falls back to valid
    $responseBody2 = Mockery::mock(StreamInterface::class);
    $responseBody2->shouldReceive('getContents')->andReturn($jsonResponse);
    $imageResponse2 = Mockery::mock(ResponseInterface::class);
    $imageResponse2->shouldReceive('getStatusCode')->andReturn(200);
    $imageResponse2->shouldReceive('getBody')->andReturn($responseBody2);

    $malformedValBody = Mockery::mock(StreamInterface::class);
    $malformedValBody->shouldReceive('getContents')->andReturn(json_encode(['candidates' => [['content' => ['parts' => [['text' => 'not json at all']]]]]]));
    $malformedValResponse = Mockery::mock(ResponseInterface::class);
    $malformedValResponse->shouldReceive('getStatusCode')->andReturn(200);
    $malformedValResponse->shouldReceive('getBody')->andReturn($malformedValBody);

    $this->httpClient->shouldReceive('sendRequest')
        ->twice()
        ->andReturn($imageResponse2, $malformedValResponse);

    $path2 = $generator->generate($this->dummyImage, 'G', 'Short');
    expect(file_exists($path2))->toBeTrue();

    // Third generate() call: responses missing candidates/content/parts structure
    $emptyCandidatesBody = Mockery::mock(StreamInterface::class);
    $emptyCandidatesBody->shouldReceive('getContents')->andReturn(json_encode([]));
    $emptyCandidatesResponse = Mockery::mock(ResponseInterface::class);
    $emptyCandidatesResponse->shouldReceive('getStatusCode')->andReturn(200);
    $emptyCandidatesResponse->shouldReceive('getBody')->andReturn($emptyCandidatesBody);

    $missingContentBody = Mockery::mock(StreamInterface::class);
    $missingContentBody->shouldReceive('getContents')->andReturn(json_encode(['candidates' => [[]]]));
    $missingContentResponse = Mockery::mock(ResponseInterface::class);
    $missingContentResponse->shouldReceive('getStatusCode')->andReturn(200);
    $missingContentResponse->shouldReceive('getBody')->andReturn($missingContentBody);

    $missingPartsBody = Mockery::mock(StreamInterface::class);
    $missingPartsBody->shouldReceive('getContents')->andReturn(json_encode(['candidates' => [['content' => []]]]));
    $missingPartsResponse = Mockery::mock(ResponseInterface::class);
    $missingPartsResponse->shouldReceive('getStatusCode')->andReturn(200);
    $missingPartsResponse->shouldReceive('getBody')->andReturn($missingPartsBody);

    $responseBody3 = Mockery::mock(StreamInterface::class);
    $responseBody3->shouldReceive('getContents')->andReturn($jsonResponse);
    $imageResponse3 = Mockery::mock(ResponseInterface::class);
    $imageResponse3->shouldReceive('getStatusCode')->andReturn(200);
    $imageResponse3->shouldReceive('getBody')->andReturn($responseBody3);

    $this->httpClient->shouldReceive('sendRequest')
        ->times(3)
        ->andReturn($emptyCandidatesResponse, $imageResponse3, $missingContentResponse);

    $path3 = $generator->generate($this->dummyImage, 'G', 'A long description with more than five words');
    expect(file_exists($path3))->toBeTrue();

    $responseBody4 = Mockery::mock(StreamInterface::class);
    $responseBody4->shouldReceive('getContents')->andReturn($jsonResponse);
    $imageResponse4 = Mockery::mock(ResponseInterface::class);
    $imageResponse4->shouldReceive('getStatusCode')->andReturn(200);
    $imageResponse4->shouldReceive('getBody')->andReturn($responseBody4);

    $this->httpClient->shouldReceive('sendRequest')
        ->twice()
        ->andReturn($imageResponse4, $missingPartsResponse);

    $path4 = $generator->generate($this->dummyImage, 'G', 'Short');
    expect(file_exists($path4))->toBeTrue();
});

it('keeps titles with up to 5 words and 30 characters directly and ignores standalone dash separators', function () {
    $generator = new GeminiCoverGenerator($this->imageProcessor, $this->tempDir, null, null, $this->httpClient, $this->requestFactory, $this->streamFactory, 'key');

    $request = Mockery::mock(RequestInterface::class);
    $request->shouldReceive('withHeader')->andReturnSelf();
    $request->shouldReceive('withBody')->andReturnSelf();
    $this->requestFactory->shouldReceive('createRequest')->andReturn($request);

    $capturedBodies = [];
    $this->streamFactory->shouldReceive('createStream')
        ->andReturnUsing(function (string $content) use (&$capturedBodies) {
            $capturedBodies[] = $content;

            return Mockery::mock(StreamInterface::class);
        });

    $img = imagecreatetruecolor(10, 10);
    ob_start();
    imagejpeg($img);
    $b64 = base64_encode(ob_get_clean());
    unset($img);
    $jsonResponse = json_encode(['candidates' => [['content' => ['parts' => [['inlineData' => ['mime_type' => 'image/jpeg', 'data' => $b64]]]]]]]);
    $responseBody = Mockery::mock(StreamInterface::class);
    $responseBody->shouldReceive('getContents')->andReturn($jsonResponse);
    $imageResponse = Mockery::mock(ResponseInterface::class);
    $imageResponse->shouldReceive('getStatusCode')->andReturn(200);
    $imageResponse->shouldReceive('getBody')->andReturn($responseBody);

    // 2 calls for "Chapter 12 - All That Remains" (5 words, 29 chars)
    // + 2 calls for empty string "   "
    // + 2 calls for separator-only string " - | — – : "
    // + 2 calls for exact 30-char boundary "Chapter 12: All That Remains!!" (5 words, 30 chars)
    // + 2 calls for multibyte UTF-8 string "Глава 12 — Всё что осталось" (4 words, 27 Unicode chars, 49 bytes)
    $this->httpClient->shouldReceive('sendRequest')
        ->times(10)
        ->andReturn(
            $imageResponse,
            $this->validationResponse,
            $imageResponse,
            $this->validationResponse,
            $imageResponse,
            $this->validationResponse,
            $imageResponse,
            $this->validationResponse,
            $imageResponse,
            $this->validationResponse
        );

    $path1 = $generator->generate($this->dummyImage, 'A Plague Tale: Innocence', 'Chapter 12 - All That Remains');
    expect(file_exists($path1))->toBeTrue();
    expect($capturedBodies[0])->toContain('Render EXACTLY this text: \"Chapter 12 - All That Remains\"');

    $path2 = $generator->generate($this->dummyImage, 'A Plague Tale: Innocence', '   ');
    expect(file_exists($path2))->toBeTrue();

    $path3 = $generator->generate($this->dummyImage, 'A Plague Tale: Innocence', ' - | — – : ');
    expect(file_exists($path3))->toBeTrue();

    $exact30Chars = 'Chapter 12: All That Remains!!'; // 30 characters, 5 words
    $path4 = $generator->generate($this->dummyImage, 'A Plague Tale: Innocence', $exact30Chars);
    expect(file_exists($path4))->toBeTrue();
    expect($capturedBodies[6])->toContain('Render EXACTLY this text: \"Chapter 12: All That Remains!!\"');

    $utf8Under30Chars = 'Глава 12 — Всё что осталось'; // 27 Unicode chars (49 bytes), 4 words
    $path5 = $generator->generate($this->dummyImage, 'A Plague Tale: Innocence', $utf8Under30Chars);
    expect(file_exists($path5))->toBeTrue();
});

it('generates short title with specificity rules when input exceeds 30 characters or 5 words', function () {
    $generator = new GeminiCoverGenerator($this->imageProcessor, $this->tempDir, null, null, $this->httpClient, $this->requestFactory, $this->streamFactory, 'key');

    $request = Mockery::mock(RequestInterface::class);
    $request->shouldReceive('withHeader')->andReturnSelf();
    $request->shouldReceive('withBody')->andReturnSelf();
    $this->requestFactory->shouldReceive('createRequest')->andReturn($request);

    $capturedBodies = [];
    $this->streamFactory->shouldReceive('createStream')
        ->andReturnUsing(function (string $content) use (&$capturedBodies) {
            $capturedBodies[] = $content;

            return Mockery::mock(StreamInterface::class);
        });

    $img = imagecreatetruecolor(10, 10);
    ob_start();
    imagejpeg($img);
    $b64 = base64_encode(ob_get_clean());
    unset($img);
    $jsonResponse = json_encode(['candidates' => [['content' => ['parts' => [['inlineData' => ['mime_type' => 'image/jpeg', 'data' => $b64]]]]]]]);
    $responseBody = Mockery::mock(StreamInterface::class);
    $responseBody->shouldReceive('getContents')->andReturn($jsonResponse);
    $imageResponse = Mockery::mock(ResponseInterface::class);
    $imageResponse->shouldReceive('getStatusCode')->andReturn(200);
    $imageResponse->shouldReceive('getBody')->andReturn($responseBody);

    $textJsonResponse = json_encode(['candidates' => [['content' => ['parts' => [['text' => 'SHADOWHEART: BEST BUILD?!']]]]]]);
    $textResponseBody = Mockery::mock(StreamInterface::class);
    $textResponseBody->shouldReceive('getContents')->andReturn($textJsonResponse);
    $textResponse = Mockery::mock(ResponseInterface::class);
    $textResponse->shouldReceive('getStatusCode')->andReturn(200);
    $textResponse->shouldReceive('getBody')->andReturn($textResponseBody);

    $this->httpClient->shouldReceive('sendRequest')
        ->times(9)
        ->andReturn(
            $textResponse,
            $imageResponse,
            $this->validationResponse,
            $textResponse,
            $imageResponse,
            $this->validationResponse,
            $textResponse,
            $imageResponse,
            $this->validationResponse
        );

    // 4 words, 37 characters (> 30 chars)
    $path = $generator->generate($this->dummyImage, 'Baldur\'s Gate 3', 'Shadowheart Complete Character Review');
    expect(file_exists($path))->toBeTrue();
    expect($capturedBodies[0])
        ->toContain('Game: Baldur\'s Gate 3')
        ->toContain('Input: Shadowheart Complete Character Review')
        ->toContain('1. PRESERVE CONCRETE SPECIFICS (CRITICAL):')
        ->toContain('NEVER turn \"Chapter 12 - All That Remains\" into \"NOTHING LEFT TO LOSE?!\"')
        ->toContain('2. VISUAL FIT & LENGTH DECISION:')
        ->toContain('strictly at most 30 characters')
        ->toContain('3. STRIP SEO NOISE & GAME TITLE:')
        ->toContain('CH. 12: ALL THAT REMAINS?!')
        ->toContain('Output ONLY the final headline phrase in UPPERCASE');
    expect($capturedBodies[1])->toContain('Render EXACTLY this text: \"SHADOWHEART: BEST BUILD?!\"');

    // Exact 31-character boundary (4 words, 31 chars > 30 chars)
    $path2 = $generator->generate($this->dummyImage, 'Baldur\'s Gate 3', 'Shadowheart Complete Build Test');
    expect(file_exists($path2))->toBeTrue();

    // 6 words, 23 characters (<= 30 chars, > 5 words)
    $path3 = $generator->generate($this->dummyImage, 'Baldur\'s Gate 3', 'Act 1 Part 2 Boss Fight');
    expect(file_exists($path3))->toBeTrue();
});
