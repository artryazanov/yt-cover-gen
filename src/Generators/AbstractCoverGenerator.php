<?php

declare(strict_types=1);

namespace Artryazanov\YtCoverGen\Generators;

use Artryazanov\YtCoverGen\Contracts\CoverGeneratorInterface;
use Artryazanov\YtCoverGen\Support\ImageProcessor;
use Psr\Log\LoggerInterface;
use RuntimeException;

abstract class AbstractCoverGenerator implements CoverGeneratorInterface
{
    protected const MAX_WORDS_FOR_DIRECT_OUTPUT = 5;

    protected ImageProcessor $imageProcessor;

    protected string $outputPath;

    protected string $model;

    protected string $textModel;

    protected ?LoggerInterface $logger;

    public function __construct(
        ImageProcessor $imageProcessor,
        string $outputPath,
        string $model,
        string $textModel,
        ?LoggerInterface $logger = null
    ) {
        $this->imageProcessor = $imageProcessor;
        $this->outputPath = $outputPath;
        $this->model = $model;
        $this->textModel = $textModel;
        $this->logger = $logger;
    }

    public function generate(string $imagePath, string $gameName, string $videoDescription, ?string $gameCoverPath = null): string
    {
        if (! file_exists($imagePath)) {
            throw new RuntimeException("Image file not found: $imagePath");
        }

        $words = preg_split('/\s+/u', trim($videoDescription), -1, PREG_SPLIT_NO_EMPTY);
        $wordCount = is_array($words) ? count($words) : 0;

        if ($wordCount <= self::MAX_WORDS_FOR_DIRECT_OUTPUT) {
            $shortTitle = $videoDescription;
        } else {
            $shortTitle = $this->generateShortTitle($gameName, $videoDescription);
        }

        if ($gameCoverPath !== null && $gameCoverPath !== '') {
            $gameCoverPath = $this->getCleanLogo($gameCoverPath);
        } else {
            $gameCoverPath = null;
        }

        $prompt = $this->buildPrompt($gameName, $shortTitle, $videoDescription, $gameCoverPath);

        $remarks = '';
        $attempts = 0;
        $maxAttempts = 3;
        $generatedImagePath = '';

        while ($attempts < $maxAttempts) {
            if ($generatedImagePath !== '' && file_exists($generatedImagePath)) {
                @unlink($generatedImagePath);
            }

            $currentPrompt = $prompt;
            if ($remarks !== '') {
                $currentPrompt .= "\n\nIMPORTANT: The previous generation had the following issues. Please FIX them:\n".$remarks;
            }

            $generatedImagePath = $this->doGenerate($imagePath, $currentPrompt, $gameCoverPath);

            $validationResult = $this->validateGeneratedCover($generatedImagePath, $gameName, $shortTitle);

            if ($validationResult['is_valid']) {
                return $generatedImagePath;
            }

            $remarks = $validationResult['remarks'];
            $attempts++;

            $this->logger?->warning("Generated cover failed validation (attempt {$attempts}/{$maxAttempts})", [
                'remarks' => $remarks,
            ]);
        }

        return $generatedImagePath;
    }

    abstract protected function generateShortTitle(string $gameName, string $videoDescription): string;

    abstract protected function buildPrompt(string $gameName, string $generatedTitle, string $originalDescription, ?string $gameCoverPath = null): string;

    abstract protected function doGenerate(string $imagePath, string $prompt, ?string $gameCoverPath = null): string;

    /**
     * @return array{is_valid: bool, remarks: string}
     */
    abstract protected function validateGeneratedCover(string $generatedImagePath, string $gameName, string $shortTitle): array;

    protected function getShortTitleSystemPrompt(string $gameName, string $videoDescription): string
    {
        return "Condense the provided text into a short, punchy 2-5 word clickbaity phrase for a YouTube gaming video thumbnail.\n\n"
            ."Game: {$gameName}\n"
            ."Input: {$videoDescription}\n\n"
            .'Output ONLY the final short phrase, without quotes, introductions, or explanations.';
    }

    abstract protected function generateCleanLogo(string $originalLogoPath, string $cachePath): string;

    protected function getCleanLogo(string $originalLogoPath): ?string
    {
        if (! file_exists($originalLogoPath)) {
            $this->logger?->warning("Game cover file not found, skipping logo reference: {$originalLogoPath}");

            return null;
        }

        $hash = @md5_file($originalLogoPath);
        if ($hash === false) {
            throw new RuntimeException("Failed to calculate hash for logo file: {$originalLogoPath}");
        }

        $logosDir = rtrim($this->outputPath, '/\\').'/logos';

        if (! is_dir($logosDir) && ! @mkdir($logosDir, 0775, true) && ! is_dir($logosDir)) {
            throw new RuntimeException("Failed to create logos cache directory: {$logosDir}");
        }

        $cachePath = $logosDir.'/'.$hash.'.jpg';

        if (file_exists($cachePath)) {
            return $cachePath;
        }

        return $this->generateCleanLogo($originalLogoPath, $cachePath);
    }
}
