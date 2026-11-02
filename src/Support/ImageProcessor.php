<?php

declare(strict_types=1);

namespace Artryazanov\YtCoverGen\Support;

use GdImage;
use RuntimeException;

class ImageProcessor
{
    private const IMAGE_FORMAT = 'jpeg';

    /**
     * Ensure the image matches the target aspect ratio (using center-crop) and save it.
     *
     * @param  string  $imageData  Binary image data.
     * @param  string  $outputPath  Directory to save the image to.
     * @param  string|null  $filename  Optional filename.
     * @param  string  $aspectRatio  Target aspect ratio (e.g. '16:9', '9:16', '1:1').
     * @return string Full path to the saved image.
     */
    public function processAndSave(
        string $imageData,
        string $outputPath,
        ?string $filename = null,
        string $aspectRatio = '16:9'
    ): string {
        $src = @imagecreatefromstring($imageData);
        if ($src === false) {
            throw new RuntimeException('Failed to create image from provided data');
        }

        $srcWidth = max(1, imagesx($src));
        $srcHeight = max(1, imagesy($src));

        [$ratioW, $ratioH] = $this->parseAspectRatio($aspectRatio);
        $targetRatio = $ratioW / $ratioH;
        $srcRatio = $srcWidth / $srcHeight;

        if ($srcRatio > $targetRatio) {
            $cropHeight = $srcHeight;
            $cropWidth = max(1, (int) round($srcHeight * $targetRatio));
            $srcX = (int) floor(($srcWidth - $cropWidth) / 2);
            $srcY = 0;
        } else {
            $cropWidth = $srcWidth;
            $cropHeight = max(1, (int) round($srcWidth / $targetRatio));
            $srcX = 0;
            $srcY = (int) floor(($srcHeight - $cropHeight) / 2);
        }

        $dst = imagecreatetruecolor($cropWidth, $cropHeight);
        if ($dst === false) {
            unset($src);
            throw new RuntimeException('Failed to allocate canvas for processed image');
        }

        $white = imagecolorallocate($dst, 255, 255, 255);
        if ($white !== false) {
            imagefilledrectangle($dst, 0, 0, $cropWidth, $cropHeight, $white);
        }
        imagealphablending($dst, true);

        imagecopyresampled(
            $dst,
            $src,
            0,
            0,
            $srcX,
            $srcY,
            $cropWidth,
            $cropHeight,
            $cropWidth,
            $cropHeight
        );

        unset($src);

        return $this->saveGdImage($dst, $outputPath, $filename, 'cover');
    }

    /**
     * Save the image data directly to disk without resizing or enforcing aspect ratios.
     *
     * @param  string  $imageData  Binary image data.
     * @param  string  $outputPath  Directory to save the image to.
     * @param  string|null  $filename  Optional filename.
     * @return string Full path to the saved image.
     */
    public function saveRawImage(string $imageData, string $outputPath, ?string $filename = null): string
    {
        $src = @imagecreatefromstring($imageData);
        if ($src === false) {
            throw new RuntimeException('Failed to create image from provided data');
        }

        return $this->saveGdImage($src, $outputPath, $filename, 'raw');
    }

    /**
     * Convert image to Base64.
     */
    public function imageToBase64(string $path): string
    {
        $data = @file_get_contents($path);
        if ($data === false) {
            throw new RuntimeException("Failed to read image: $path");
        }

        return base64_encode($data);
    }

    /**
     * Get image MIME type.
     */
    public function getMimeType(string $path): string
    {
        if (is_file($path) && filesize($path) > 0) {
            $info = @getimagesize($path);
            if (is_array($info) && ! empty($info['mime'])) {
                return $info['mime'];
            }
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return match ($extension) {
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };
    }

    /**
     * Parse an aspect ratio string like "16:9" into positive width and height integers.
     *
     * @return array{int, int}
     */
    private function parseAspectRatio(string $aspectRatio): array
    {
        if (preg_match('/^(\d+)\s*:\s*(\d+)$/', trim($aspectRatio), $matches)) {
            $w = (int) $matches[1];
            $h = (int) $matches[2];
            if ($w > 0 && $h > 0) {
                return [$w, $h];
            }
        }

        return [16, 9];
    }

    /**
     * Encode GdImage as JPEG and write it to disk.
     */
    private function saveGdImage(GdImage $image, string $outputPath, ?string $filename, string $prefix): string
    {
        ob_start();
        imagejpeg($image, null, 90);
        $resultData = ob_get_clean();

        unset($image);

        if (! is_string($resultData) || $resultData === '') {
            throw new RuntimeException('Failed to encode image as JPEG');
        }

        if (! $filename) {
            $filename = $prefix.'_'.time().'_'.uniqid().'.'.self::IMAGE_FORMAT;
        }

        if (! is_dir($outputPath) && ! @mkdir($outputPath, 0775, true) && ! is_dir($outputPath)) {
            throw new RuntimeException("Failed to create directory {$outputPath}");
        }

        $fullPath = rtrim($outputPath, '/\\').'/'.$filename;

        if (@file_put_contents($fullPath, $resultData) === false) {
            throw new RuntimeException("Failed to save image to {$fullPath}");
        }

        @chmod($fullPath, 0664);

        return $fullPath;
    }
}
