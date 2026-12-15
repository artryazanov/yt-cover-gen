# YouTube AI Cover Generator Package Rules

## Tech Stack
*   **Type:** Framework-Agnostic PHP Library (with optional Laravel ServiceProvider integration)
*   **PHP Version:** 8.2+ (tested on PHP 8.2, 8.3, 8.4, 8.5)
*   **Required Extensions:** `ext-gd`, `ext-json`
*   **PSR Standards:** PSR-3 (`psr/log`), PSR-7 (`psr/http-message`), PSR-17 (`psr/http-factory`), PSR-18 (`psr/http-client`)
*   **Default AI Models:** Google Gemini (`gemini-nano-banana-3` for image generation & logo extraction, `gemini-4-carbon` for short title generation & cover validation)

## Code Style, Linting & Static Analysis
*   **Conventions:** Follow standard PSR-12 / Laravel Pint conventions (`composer lint` to check, `composer format` to fix).
*   **Static Analysis:** Code must pass PHPStan / Larastan at **Level 9** (`composer analyse`) with zero errors.
*   **Typing:** Use strict typing across all PHP files (`declare(strict_types=1);` and native PHP parameter/return type hints, supporting `BackedEnum|string|null` union types in public constructors and factories).
*   **PHP 8.5+ Compatibility:** Never use deprecated GD functions such as `imagedestroy()` (use `unset()` to release `GdImage` objects).
*   **Language:** Keep all code, comments, prompts, configuration files, and variables in English.

## Testing
*   **Framework:** Pest PHP (`pestphp/pest`) with Mockery and Orchestra Testbench.
*   **Coverage:** Maintain near-100% test coverage across all classes, methods, and branches. Every new feature or bugfix must include corresponding unit and feature tests.
*   **Running Tests:** Use `composer test` (or `./vendor/bin/pest`). To run with coverage, use `composer test-coverage` (or `./vendor/bin/pest --coverage` with PCOV/Xdebug enabled).

## Architecture, Security & Image Processing
*   **Framework Agnosticism:** Core classes (`src/Generators/*`, `src/Support/*`, `src/Contracts/*`, `src/Enums/*`, `src/Exceptions/*`, `src/CoverGeneratorFactory.php`) must remain completely independent of Laravel (`Illuminate\*`) and global framework helpers (`env()`, `storage_path()`, `config_path()`). Keep Laravel-specific code strictly isolated inside `src/Integrations/Laravel/YtCoverGenServiceProvider.php` and `config/yt-cover-gen.php`.
*   **API Key Security:** Never pass `GEMINI_API_KEY` in URL query parameters (`?key=...`). Always send it via the `x-goog-api-key` HTTP header to prevent credential leaks in HTTP client logs and exception stack traces.
*   **Fault Tolerance & Self-Correction:**
    *   Auxiliary steps (`generateShortTitle()` and `validateGeneratedCover()`) must catch `Throwable` / `ClientExceptionInterface`, log warnings via the optional PSR-3 `LoggerInterface`, and gracefully fall back without breaking cover generation.
    *   Primary generation steps (`doGenerate()` and `generateCleanLogo()`) must wrap PSR-18 `ClientExceptionInterface` and non-200 API responses into `GeminiResponseException`.
    *   Always delete (`@unlink`) rejected intermediate cover files from disk before retrying in the validation loop.
*   **Headline Generation & Specificity Preservation:**
    *   `AbstractCoverGenerator::shouldGenerateShortTitle()` uses `MAX_WORDS_FOR_DIRECT_OUTPUT = 5` and `MAX_CHARS_FOR_DIRECT_OUTPUT = 30` (counting Unicode characters via `preg_match_all('/./us', ...)` without requiring `ext-mbstring`, and ignoring standalone separator tokens `-`, `–`, `—`, `|`, `:` when counting words). Compact titles within both limits bypass the text LLM and are rendered as-is.
    *   When `generateShortTitle()` is invoked for longer titles (`> 5` words or `> 30` characters), `getShortTitleSystemPrompt()` instructs the text model to strictly preserve concrete specifics (chapter/part/episode/act numbers, mission/quest titles, character/boss names, locations, builds/items), enhance them with a clickbait hook/formatting within 2–5 words and at most 30 characters in uppercase, and strip SEO boilerplate (`Walkthrough`, `Gameplay`, `No Commentary`, `4K`, and the game name).
*   **Reasoning & Response Parsing:** Filter out thinking parts (`!empty($part['thought'])`) when extracting text or image payloads from Gemini responses, and strip markdown code fences (` ```json ... ``` `) before decoding JSON in `validateGeneratedCover()`.
*   **Image Processing:** Preserve aspect ratio geometry in `ImageProcessor::processAndSave()` using center-crop (never stretch or squish images), detect real MIME types via binary headers (`getimagesize`) before falling back to file extensions, and guard `mkdir()` calls against concurrent race conditions.
