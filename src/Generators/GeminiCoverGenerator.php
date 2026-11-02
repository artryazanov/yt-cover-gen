<?php

declare(strict_types=1);

namespace Artryazanov\YtCoverGen\Generators;

use Artryazanov\YtCoverGen\Enums\GeminiAspectRatioEnum;
use Artryazanov\YtCoverGen\Enums\GeminiImageModelEnum;
use Artryazanov\YtCoverGen\Enums\GeminiResolutionEnum;
use Artryazanov\YtCoverGen\Enums\GeminiTextModelEnum;
use Artryazanov\YtCoverGen\Exceptions\GeminiResponseException;
use Artryazanov\YtCoverGen\Support\ImageProcessor;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

class GeminiCoverGenerator extends AbstractCoverGenerator
{
    private const DEFAULT_MODEL = GeminiImageModelEnum::GEMINI_NANO_BANANA_2_1->value;

    private const DEFAULT_TEXT_MODEL = GeminiTextModelEnum::GEMINI_4_ARGON->value;

    private ?ClientInterface $httpClient;

    private ?RequestFactoryInterface $requestFactory;

    private ?StreamFactoryInterface $streamFactory;

    private ?string $apiKey;

    private string $aspectRatio;

    private string $resolution;

    public function __construct(
        ImageProcessor $imageProcessor,
        ?string $outputPath = null,
        GeminiImageModelEnum|string|null $model = null,
        GeminiTextModelEnum|string|null $textModel = null,
        ?ClientInterface $httpClient = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
        ?string $apiKey = null,
        GeminiAspectRatioEnum|string|null $aspectRatio = null,
        GeminiResolutionEnum|string|null $resolution = null,
        ?LoggerInterface $logger = null
    ) {
        $resolvedModel = $model instanceof GeminiImageModelEnum
            ? $model->value
            : ($model ?: self::DEFAULT_MODEL);

        $resolvedTextModel = $textModel instanceof GeminiTextModelEnum
            ? $textModel->value
            : ($textModel ?: self::DEFAULT_TEXT_MODEL);

        parent::__construct(
            $imageProcessor,
            $outputPath ?: sys_get_temp_dir(),
            $resolvedModel,
            $resolvedTextModel,
            $logger
        );

        $this->httpClient = $httpClient;
        $this->requestFactory = $requestFactory;
        $this->streamFactory = $streamFactory;
        $this->apiKey = $apiKey;

        $resolvedAspectRatio = $aspectRatio instanceof GeminiAspectRatioEnum
            ? $aspectRatio->value
            : $aspectRatio;

        $resolvedResolution = $resolution instanceof GeminiResolutionEnum
            ? $resolution->value
            : $resolution;

        $this->aspectRatio = $resolvedAspectRatio
            ?: $this->getEnvValue('YT_COVER_GEN_GEMINI_ASPECT_RATIO')
            ?: GeminiAspectRatioEnum::RATIO_16_9->value;

        $this->resolution = $resolvedResolution
            ?: $this->getEnvValue('YT_COVER_GEN_GEMINI_RESOLUTION')
            ?: GeminiResolutionEnum::RES_1K->value;
    }

    protected function doGenerate(string $imagePath, string $prompt, ?string $gameCoverPath = null): string
    {
        $imageBase64 = $this->imageProcessor->imageToBase64($imagePath);
        $mimeType = $this->imageProcessor->getMimeType($imagePath);

        $parts = [
            [
                'text' => $prompt,
            ],
            [
                'inline_data' => [
                    'mime_type' => $mimeType,
                    'data' => $imageBase64,
                ],
            ],
        ];

        if ($gameCoverPath && file_exists($gameCoverPath)) {
            $coverBase64 = $this->imageProcessor->imageToBase64($gameCoverPath);
            $coverMimeType = $this->imageProcessor->getMimeType($gameCoverPath);

            $parts[] = [
                'text' => 'Here is the official game cover image. Use the logo from this second image as an EXACT reference for drawing the game logo in the thumbnail:',
            ];
            $parts[] = [
                'inline_data' => [
                    'mime_type' => $coverMimeType,
                    'data' => $coverBase64,
                ],
            ];
        }

        $payload = [
            'contents' => [
                [
                    'parts' => $parts,
                ],
            ],
            'generationConfig' => [
                'responseModalities' => ['TEXT', 'IMAGE'],
                'imageConfig' => [
                    'aspectRatio' => $this->aspectRatio,
                    'imageSize' => $this->resolution,
                ],
            ],
            'safetySettings' => [
                [
                    'category' => 'HARM_CATEGORY_HARASSMENT',
                    'threshold' => 'BLOCK_NONE',
                ],
                [
                    'category' => 'HARM_CATEGORY_HATE_SPEECH',
                    'threshold' => 'BLOCK_NONE',
                ],
                [
                    'category' => 'HARM_CATEGORY_SEXUALLY_EXPLICIT',
                    'threshold' => 'BLOCK_NONE',
                ],
                [
                    'category' => 'HARM_CATEGORY_DANGEROUS_CONTENT',
                    'threshold' => 'BLOCK_NONE',
                ],
            ],
        ];

        $response = $this->sendGeminiRequest($this->model, $payload);
        $bodyContents = $response->getBody()->getContents();

        if ($response->getStatusCode() !== 200) {
            throw new GeminiResponseException('Gemini API Error: '.$bodyContents);
        }

        $json = json_decode($bodyContents, true);
        $imageData = is_array($json) ? $this->extractImageFromResponse($json) : null;

        if ($imageData !== null) {
            $filename = 'gemini_beta_'.time().'_'.uniqid().'.jpg';

            return $this->imageProcessor->processAndSave(
                $imageData,
                $this->outputPath,
                $filename,
                $this->aspectRatio
            );
        }

        throw new GeminiResponseException('No image found in Gemini Beta response. Response: '.json_encode($json));
    }

    protected function generateShortTitle(string $gameName, string $videoDescription): string
    {
        $payload = [
            'contents' => [
                [
                    'parts' => [
                        [
                            'text' => $this->getShortTitleSystemPrompt($gameName, $videoDescription),
                        ],
                    ],
                ],
            ],
            'generationConfig' => [
                'temperature' => 0.7,
            ],
        ];

        try {
            $response = $this->sendGeminiRequest($this->textModel, $payload);
        } catch (Throwable $e) {
            $this->logger?->warning('Failed to generate short title via Gemini API: '.$e->getMessage());

            return $videoDescription;
        }

        if ($response->getStatusCode() !== 200) {
            $this->logger?->warning('Gemini short title generation returned non-200 status: '.$response->getStatusCode());

            return $videoDescription;
        }

        $json = json_decode($response->getBody()->getContents(), true);
        $title = (is_array($json) ? $this->extractTextFromResponse($json) : null) ?? $videoDescription;

        $cleanedTitle = trim(trim($title, '"\' '));

        return $cleanedTitle !== '' ? $cleanedTitle : $videoDescription;
    }

    protected function buildPrompt(string $gameName, string $generatedTitle, string $originalDescription, ?string $gameCoverPath = null): string
    {
        $is360 = preg_match('/\b360\b|360°|panoram|панорам/ui', $originalDescription);

        $prompt = "Act as a world-class YouTube thumbnail designer.\r\n";
        $prompt .= "Task: Create a viral, high-click-through-rate (CTR) thumbnail based on the attached gameplay screenshot.\r\n";
        $prompt .= "The game is \"$gameName\".\r\n";
        $prompt .= "Visual Style & Composition:\r\n";
        $prompt .= "    Art Direction: Strictly adhere to the official art style of \"$gameName\".";
        $prompt .= "    Subject: Enhance the main character or focal point on the screenshot.\r\n";
        $prompt .= "    Color: Vibrant and high-contrast, but strictly within the game's official color palette.\r\n";
        $prompt .= "Text & Branding:\r\n";
        $prompt .= "    1. HEADLINE: Render EXACTLY this text: \"$generatedTitle\". Do not change a single letter. Make the text MASSIVE and DOMINANT.\r\n";
        $prompt .= "    2. LOGO: Integrate the official \"$gameName\" logo in one corner. Make the logo OVERSIZED.\r\n";

        if ($gameCoverPath && file_exists($gameCoverPath)) {
            $prompt .= "       IMPORTANT: I have provided a second image which is the official game cover. Use the logo from that second image as the EXACT reference for drawing the logo.\r\n";
        }

        if ($is360) {
            $prompt .= "    3. BADGE: Add a prominent and recognizable '360° Video' logo so users immediately know it's a panoramic video.\r\n";
        }

        $prompt .= "    NEGATIVE CONSTRAINT: Do NOT duplicate the logo. Do NOT write the game name as plain text separate from the logo. Show the logo EXACTLY ONCE.\r\n";
        $prompt .= "    HEADLINE & LOGO should be maximum readability against the background.\r\n";
        $prompt .= "    Place HEADLINE & LOGO strategically so they don't cover the main focal point.\r\n";

        return $prompt;
    }

    protected function generateCleanLogo(string $originalLogoPath, string $cachePath): string
    {
        $imageBase64 = $this->imageProcessor->imageToBase64($originalLogoPath);
        $mimeType = $this->imageProcessor->getMimeType($originalLogoPath);

        $prompt = "You are an expert graphic designer. Your task is to completely isolate and recreate ONLY the main game logo/typography from the provided image.\n";
        $prompt .= "1. Draw ONLY the typography/logo. Make it large and perfectly centered.\n";
        $prompt .= "2. Background MUST be solid black. NO gradients, NO scenes.\n";
        $prompt .= "3. NO characters, NO faces, NO background scenery, NO secondary text.\n";
        $prompt .= '4. Crop closely to the logo so there is no unnecessary excess background.';

        $parts = [
            [
                'text' => $prompt,
            ],
            [
                'inline_data' => [
                    'mime_type' => $mimeType,
                    'data' => $imageBase64,
                ],
            ],
        ];

        $payload = [
            'contents' => [
                [
                    'parts' => $parts,
                ],
            ],
            'generationConfig' => [
                'responseModalities' => ['IMAGE'],
                'imageConfig' => [
                    'aspectRatio' => '16:9',
                ],
            ],
        ];

        $response = $this->sendGeminiRequest($this->model, $payload);
        $bodyContents = $response->getBody()->getContents();

        if ($response->getStatusCode() !== 200) {
            throw new GeminiResponseException('Gemini API Error (Logo Extraction): '.$bodyContents);
        }

        $json = json_decode($bodyContents, true);
        $imageData = is_array($json) ? $this->extractImageFromResponse($json) : null;

        if ($imageData !== null) {
            $dir = dirname($cachePath);
            $filename = basename($cachePath);

            return $this->imageProcessor->saveRawImage($imageData, $dir, $filename);
        }

        throw new GeminiResponseException('No image found in Gemini Beta response during logo extraction. Response: '.json_encode($json));
    }

    /**
     * @return array{is_valid: bool, remarks: string}
     */
    protected function validateGeneratedCover(string $generatedImagePath, string $gameName, string $shortTitle): array
    {
        $imageBase64 = $this->imageProcessor->imageToBase64($generatedImagePath);
        $mimeType = $this->imageProcessor->getMimeType($generatedImagePath);

        $prompt = "You are an expert YouTube thumbnail validator. Evaluate the provided generated thumbnail image.\n";
        $prompt .= "It should be a thumbnail for the game \"$gameName\" and MUST contain EXACTLY the text \"$shortTitle\".\n";
        $prompt .= "Check for spelling errors in the text, weird AI artifacts, or if the text is unreadable, corrupted, or duplicated.\n";
        $prompt .= "Respond in strictly valid JSON format with two keys:\n";
        $prompt .= "- \"is_valid\": boolean (true if the image is great and has no errors, false otherwise)\n";
        $prompt .= '- "remarks": string (if is_valid is false, detail the exact issues to fix and what to avoid. If true, leave empty.)';

        $payload = [
            'contents' => [
                [
                    'parts' => [
                        [
                            'text' => $prompt,
                        ],
                        [
                            'inline_data' => [
                                'mime_type' => $mimeType,
                                'data' => $imageBase64,
                            ],
                        ],
                    ],
                ],
            ],
            'generationConfig' => [
                'temperature' => 0.2,
                'responseMimeType' => 'application/json',
            ],
        ];

        try {
            $response = $this->sendGeminiRequest($this->textModel, $payload);
        } catch (Throwable $e) {
            $this->logger?->warning('Failed to validate cover via Gemini API: '.$e->getMessage());

            return ['is_valid' => true, 'remarks' => ''];
        }

        if ($response->getStatusCode() !== 200) {
            $this->logger?->warning('Gemini cover validation returned non-200 status: '.$response->getStatusCode());

            return ['is_valid' => true, 'remarks' => ''];
        }

        $json = json_decode($response->getBody()->getContents(), true);
        $text = (is_array($json) ? $this->extractTextFromResponse($json) : null) ?? '';

        $cleanText = trim($text);
        if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/is', $cleanText, $matches)) {
            $cleanText = $matches[1];
        }

        $result = json_decode($cleanText, true);

        if (json_last_error() === JSON_ERROR_NONE && is_array($result) && isset($result['is_valid'])) {
            return [
                'is_valid' => (bool) $result['is_valid'],
                'remarks' => isset($result['remarks']) && is_scalar($result['remarks']) ? (string) $result['remarks'] : '',
            ];
        }

        return ['is_valid' => true, 'remarks' => ''];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function sendGeminiRequest(string $modelName, array $payload): ResponseInterface
    {
        if (! $this->httpClient || ! $this->apiKey) {
            throw new RuntimeException('PSR Client and API Key required for Gemini models.');
        }

        if (! $this->requestFactory || ! $this->streamFactory) {
            throw new RuntimeException('PSR RequestFactory and StreamFactory required for Gemini models.');
        }

        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$modelName}:generateContent";

        $request = $this->requestFactory->createRequest('POST', $url)
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('x-goog-api-key', $this->apiKey);

        $body = $this->streamFactory->createStream(json_encode($payload, JSON_THROW_ON_ERROR));
        $request = $request->withBody($body);

        try {
            return $this->httpClient->sendRequest($request);
        } catch (ClientExceptionInterface $e) {
            throw new GeminiResponseException('Gemini HTTP Client Error: '.$e->getMessage(), $e->getCode(), $e);
        }
    }

    /**
     * Extract binary image data from a Gemini response, ignoring thinking parts.
     *
     * @param  array<mixed, mixed>  $json
     */
    private function extractImageFromResponse(array $json): ?string
    {
        foreach ($this->extractPartsFromResponse($json) as $part) {
            $inlineData = $part['inlineData'] ?? $part['inline_data'] ?? null;
            if (! is_array($inlineData)) {
                continue;
            }

            $base64Data = $inlineData['data'] ?? null;
            if (is_string($base64Data) && $base64Data !== '') {
                $decoded = base64_decode($base64Data, true);
                if ($decoded !== false && $decoded !== '') {
                    return $decoded;
                }
            }
        }

        return null;
    }

    /**
     * Extract text output from a Gemini response, ignoring thinking parts.
     *
     * @param  array<mixed, mixed>  $json
     */
    private function extractTextFromResponse(array $json): ?string
    {
        foreach ($this->extractPartsFromResponse($json) as $part) {
            if (isset($part['text']) && is_string($part['text'])) {
                return $part['text'];
            }
        }

        return null;
    }

    /**
     * Extract non-thinking parts array from a decoded Gemini response.
     *
     * @param  array<mixed, mixed>  $json
     * @return list<array<mixed, mixed>>
     */
    private function extractPartsFromResponse(array $json): array
    {
        $candidates = $json['candidates'] ?? null;
        if (! is_array($candidates) || ! isset($candidates[0]) || ! is_array($candidates[0])) {
            return [];
        }

        $content = $candidates[0]['content'] ?? null;
        if (! is_array($content)) {
            return [];
        }

        $parts = $content['parts'] ?? null;
        if (! is_array($parts)) {
            return [];
        }

        $result = [];
        foreach ($parts as $part) {
            if (is_array($part) && empty($part['thought'])) {
                $result[] = $part;
            }
        }

        return $result;
    }

    private function getEnvValue(string $key): ?string
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
