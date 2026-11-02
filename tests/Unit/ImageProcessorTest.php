<?php

use Artryazanov\YtCoverGen\Support\ImageProcessor;

beforeEach(function () {
    $this->processor = new ImageProcessor;
    $this->tempDir = sys_get_temp_dir().'/yt_cover_gen_tests_'.uniqid();
    mkdir($this->tempDir);
});

afterEach(function () {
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

it('can process and save an image with default 16:9 aspect ratio', function () {
    $img = imagecreatetruecolor(100, 100);
    imagefilledrectangle($img, 0, 0, 99, 99, imagecolorallocate($img, 255, 255, 255));
    ob_start();
    imagejpeg($img);
    $data = ob_get_clean();
    unset($img);

    $path = $this->processor->processAndSave($data, $this->tempDir, 'test.jpg');

    expect($path)->toBe($this->tempDir.'/test.jpg');
    expect(file_exists($path))->toBeTrue();

    // 100 * 9 / 16 = 56.25 -> 56
    $size = getimagesize($path);
    expect($size[0])->toBe(100);
    expect($size[1])->toBe(56);
});

it('center-crops image to target 9:16 aspect ratio without stretching', function () {
    $img = imagecreatetruecolor(100, 100);
    imagefilledrectangle($img, 0, 0, 99, 99, imagecolorallocate($img, 255, 255, 255));
    ob_start();
    imagejpeg($img);
    $data = ob_get_clean();
    unset($img);

    $path = $this->processor->processAndSave($data, $this->tempDir, 'shorts.jpg', '9:16');

    $size = getimagesize($path);
    expect($size[0])->toBe(56);
    expect($size[1])->toBe(100);
});

it('preserves center pixels during 16:9 crop without squishing top and bottom borders', function () {
    $img = imagecreatetruecolor(100, 100);
    $red = imagecolorallocate($img, 255, 0, 0);
    $green = imagecolorallocate($img, 0, 255, 0);

    // Fill entire image with red, then middle 60px (y=20..79) with green
    imagefilledrectangle($img, 0, 0, 99, 99, $red);
    imagefilledrectangle($img, 0, 20, 99, 79, $green);

    ob_start();
    imagepng($img);
    $data = ob_get_clean();
    unset($img);

    $path = $this->processor->processAndSave($data, $this->tempDir, 'cropped.jpg', '16:9');

    $resultImg = imagecreatefromjpeg($path);
    // At y=2 (near top of 56px cropped image, which corresponds to y=24 of source), pixel must be green
    $rgb = imagecolorat($resultImg, 50, 2);
    $r = ($rgb >> 16) & 0xFF;
    $g = ($rgb >> 8) & 0xFF;
    unset($resultImg);

    expect($g)->toBeGreaterThan(200);
    expect($r)->toBeLessThan(50);
});

it('can save raw image with auto-generated filename', function () {
    $img = imagecreatetruecolor(20, 20);
    ob_start();
    imagejpeg($img);
    $data = ob_get_clean();
    unset($img);

    $rawDir = $this->tempDir.'/rawdir';
    $path = $this->processor->saveRawImage($data, $rawDir);

    expect(file_exists($path))->toBeTrue();
    expect(basename($path))->toStartWith('raw_');

    unlink($path);
    rmdir($rawDir);
});

it('falls back to 16:9 when aspect ratio string is invalid', function () {
    $img = imagecreatetruecolor(100, 100);
    ob_start();
    imagejpeg($img);
    $data = ob_get_clean();
    unset($img);

    $path = $this->processor->processAndSave($data, $this->tempDir, 'fallback.jpg', 'invalid');

    $size = getimagesize($path);
    expect($size[0])->toBe(100);
    expect($size[1])->toBe(56);
});

it('can save raw image without distortion', function () {
    $img = imagecreatetruecolor(100, 100);
    imagefilledrectangle($img, 0, 0, 99, 99, imagecolorallocate($img, 255, 255, 255));
    ob_start();
    imagejpeg($img);
    $data = ob_get_clean();
    unset($img);

    $path = $this->processor->saveRawImage($data, $this->tempDir, 'raw.jpg');

    expect($path)->toBe($this->tempDir.'/raw.jpg');
    expect(file_exists($path))->toBeTrue();

    $size = getimagesize($path);
    expect($size[0])->toBe(100);
    expect($size[1])->toBe(100);
});

it('can convert image to base64', function () {
    $path = $this->tempDir.'/test_base64.txt';
    file_put_contents($path, 'hello world');

    $base64 = $this->processor->imageToBase64($path);

    expect($base64)->toBe(base64_encode('hello world'));
});

it('can get correct mime type from extension fallback and real binary content', function () {
    $files = [
        'test.png' => 'image/png',
        'test.gif' => 'image/gif',
        'test.webp' => 'image/webp',
        'test.jpg' => 'image/jpeg',
        'test.jpeg' => 'image/jpeg',
    ];

    foreach ($files as $file => $mime) {
        $path = $this->tempDir.'/'.$file;
        touch($path);
        expect($this->processor->getMimeType($path))->toBe($mime);
    }

    // Real PNG saved without .png extension
    $realPngWithoutExt = $this->tempDir.'/upload_tmp_file';
    $img = imagecreatetruecolor(10, 10);
    imagepng($img, $realPngWithoutExt);
    unset($img);

    expect($this->processor->getMimeType($realPngWithoutExt))->toBe('image/png');
});

it('throws exception when creating image from invalid data', function () {
    $this->processor->processAndSave('invalid_data', $this->tempDir, 'test.jpg');
})->throws(RuntimeException::class, 'Failed to create image from provided data');

it('throws exception when saving raw image from invalid data', function () {
    $this->processor->saveRawImage('invalid_data', $this->tempDir, 'raw.jpg');
})->throws(RuntimeException::class, 'Failed to create image from provided data');

it('throws exception when reading invalid image for base64', function () {
    $this->processor->imageToBase64($this->tempDir.'/does_not_exist.jpg');
})->throws(RuntimeException::class);

it('generates filename and creates dir when saving', function () {
    $img = imagecreatetruecolor(10, 10);
    ob_start();
    imagejpeg($img);
    $data = ob_get_clean();
    unset($img);

    $newDir = $this->tempDir.'/newdir';
    $path = $this->processor->processAndSave($data, $newDir);

    expect(file_exists($path))->toBeTrue();
    expect(dirname($path))->toBe($newDir);
    expect(pathinfo($path, PATHINFO_EXTENSION))->toBe('jpeg');

    unlink($path);
    rmdir($newDir);
});
