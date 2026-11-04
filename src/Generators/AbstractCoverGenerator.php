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

    protected const MAX_CHARS_FOR_DIRECT_OUTPUT = 30;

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

        if (! $this->shouldGenerateShortTitle($videoDescription)) {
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

    protected function shouldGenerateShortTitle(string $videoDescription): bool
    {
        $trimmed = trim($videoDescription);
        if ($trimmed === '') {
            return false;
        }

        if ((int) preg_match_all('/./us', $trimmed) > self::MAX_CHARS_FOR_DIRECT_OUTPUT) {
            return true;
        }

        $words = preg_split('/[\s\-–—|:]+/u', $trimmed, -1, PREG_SPLIT_NO_EMPTY);
        $wordCount = is_array($words) ? count($words) : 0;

        return $wordCount > self::MAX_WORDS_FOR_DIRECT_OUTPUT;
    }

    protected function getShortTitleSystemPrompt(string $gameName, string $videoDescription): string
    {
        return "You are an expert YouTube gaming thumbnail copywriter.\n"
            ."Turn the provided video title/description into a short, high-CTR thumbnail headline that fits comfortably on a cover image.\n\n"
            ."Game: {$gameName}\n"
            ."Input: {$videoDescription}\n\n"
            ."Follow these strict rules:\n"
            ."1. PRESERVE CONCRETE SPECIFICS (CRITICAL):\n"
            ."   - If the input mentions a specific part of the game (Chapter/Part/Episode/Act number, Mission/Quest name, Character/Boss name, Location/Area, or specific Build/Item), you MUST keep that specific subject as the core of the headline.\n"
            ."   - NEVER replace a specific chapter, mission, location, or character with a generic abstract cliché (e.g., NEVER turn \"Chapter 12 - All That Remains\" into \"NOTHING LEFT TO LOSE?!\").\n"
            ."   - Keep the concrete title/subject recognizable and enhance it with clickbait energy, intrigue, or a short hook (e.g., \"CH. 12: ALL THAT REMAINS?!\" or \"ALL THAT REMAINS: THE TRAP!\").\n"
            ."   - Use compact prefixes like \"CH. 12:\" or \"EP. 5:\" when needed so both the number and mission/hook fit comfortably.\n"
            ."2. VISUAL FIT & LENGTH DECISION:\n"
            ."   - Target 2–5 words and strictly at most 30 characters so the text renders in massive, readable font on the thumbnail.\n"
            ."   - Decide intelligently: if a concrete title already fits well within 30 characters, keep its core wording and only polish its formatting/punctuation for clickbait impact; if it is too long, condense it while preserving the specific subject.\n"
            ."3. STRIP SEO NOISE & GAME TITLE:\n"
            ."   - Remove generic metadata like \"Walkthrough\", \"Gameplay\", \"No Commentary\", \"Let's Play\", \"4K\", \"60FPS\", and do NOT include the game name \"{$gameName}\" (the game logo is rendered separately).\n"
            ."   - If the input is a generic walkthrough without specific chapters/missions (e.g. \"FULL GAME - Walkthrough\"), create a punchy headline for that format (e.g. \"FULL GAME WALKTHROUGH!\").\n\n"
            ."Examples:\n"
            ."- Input: \"Chapter 12 - All That Remains | A Plague Tale: Innocence | Walkthrough, Gameplay, No Commentary, 4K\"\n"
            ."  Output: CH. 12: ALL THAT REMAINS?!\n"
            ."- Input: \"Chapter 14 - Investigating the Secret Underground Cathedral\"\n"
            ."  Output: CH. 14: CATHEDRAL SECRET!\n"
            ."- Input: \"Shadowheart Complete Character Review and Best Cleric Build\"\n"
            ."  Output: SHADOWHEART: BEST BUILD?!\n"
            ."- Input: \"Fighting Malenia Blade of Miquella Boss Fight\"\n"
            ."  Output: MALENIA: IMPOSSIBLE BOSS?!\n\n"
            .'Output ONLY the final headline phrase in UPPERCASE, without quotes, introductions, or explanations.';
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
