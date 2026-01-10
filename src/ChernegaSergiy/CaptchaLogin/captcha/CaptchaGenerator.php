<?php

/*
 *
 *   ____            _       _           _                _
 *  / ___|__ _ _ __ | |_ ___| |__   __ _| |    ___   __ _(_)_ __
 * | |   / _` | '_ \| __/ __| '_ \ / _` | |   / _ \ / _` | | '_ \
 * | |__| (_| | |_) | || (__| | | | (_| | |__| (_) | (_| | | | | |
 *  \____\__,_| .__/ \__\___|_| |_|\__,_|_____\___/ \__, |_|_| |_|
 *            |_|                                   |___/
 *
 * This program is free software: you can redistribute and/or modify
 * it under the terms of the CSSM Unlimited License v2.0.
 *
 * This license permits unlimited use, modification, and distribution
 * for any purpose while maintaining authorship attribution.
 *
 * The software is provided "as is" without warranty of any kind.
 *
 * @author Sergiy Chernega
 * @link https://chernega.eu.org/
 *
 *
 */

declare(strict_types=1);

namespace ChernegaSergiy\CaptchaLogin\captcha;

use InvalidArgumentException;
use RuntimeException;

/**
 * Improved captcha generation with enhanced security and error handling.
 * Based on original algorithm from tarunk04/Captcha_Generator.
 */
class CaptchaGenerator {

    /** @var string[] */
    private array $fonts = [];
    private bool $useFreetype;
    private float $scale;

    public function __construct(string $fontsDir, bool $useFreetype = true, float $scale = 1.0) {
        $this->useFreetype = $useFreetype;
        $this->scale = $scale > 0 ? $scale : 1.0;

        if ($this->useFreetype) {
            if (!is_dir($fontsDir)) {
                throw new InvalidArgumentException("Fonts directory does not exist: {$fontsDir}");
            }

            if (!is_readable($fontsDir)) {
                throw new InvalidArgumentException("Fonts directory is not readable: {$fontsDir}");
            }

            $this->loadFonts($fontsDir);
        }
    }

    private function loadFonts(string $fontsDir): void {
        $files = scandir($fontsDir);
        if ($files === false) {
            throw new RuntimeException("Failed to scan fonts directory: {$fontsDir}");
        }

        foreach ($files as $file) {
            if (preg_match('/\.ttf$/i', $file)) {
                $fontPath = $fontsDir . DIRECTORY_SEPARATOR . $file;
                if (is_readable($fontPath)) {
                    $this->fonts[] = $fontPath;
                }
            }
        }

        if (empty($this->fonts)) {
            throw new RuntimeException("No readable TTF fonts found in: {$fontsDir}");
        }
    }

    public function generateCode(int $length = 5, string $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'): string {
        if ($length < 1 || $length > 8) {
            throw new InvalidArgumentException("Length must be between 1 and 8 characters");
        }

        if (empty($chars)) {
            $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        }

        $code = '';
        $max = strlen($chars) - 1;

        for ($i = 0; $i < $length; ++$i) {
            $code .= $chars[random_int(0, $max)];
        }

        return $code;
    }

    public function draw(string $code, string $filename): void {
        if (empty($code)) {
            throw new InvalidArgumentException("Code cannot be empty");
        }

        if (empty($filename)) {
            throw new InvalidArgumentException("Filename cannot be empty");
        }

        $width = 128;
        $height = 128;

        $image = imagecreatetruecolor($width, $height);
        if ($image === false) {
            throw new RuntimeException("Failed to create image canvas");
        }

        try {
            $this->renderCaptcha($image, $code, $width, $height);

            if (!imagepng($image, $filename)) {
                throw new RuntimeException("Failed to save image to: {$filename}");
            }
        } finally {
            imagedestroy($image);
        }
    }

    private function renderCaptcha($image, string $code, int $width, int $height): void {
        $white = imagecolorallocate($image, 255, 255, 255);
        if ($white === false) {
            throw new RuntimeException("Failed to allocate background color");
        }
        imagefilledrectangle($image, 0, 0, $width, $height, $white);

        $this->addNoise($image, $width, $height);

        $this->renderCharacters($image, $code, $width, $height);
    }

    private function addNoise($image, int $width, int $height): void {
        $lineCount = random_int(25, 35);
        for ($i = 0; $i < $lineCount; ++$i) {
            $color = imagecolorallocate($image, random_int(0, 220), random_int(0, 220), random_int(0, 220));
            imageline(
                $image,
                random_int(0, $width - 1),
                random_int(0, $height - 1),
                random_int(0, $width - 1),
                random_int(0, $height - 1),
                $color
            );
        }

        $dotCount = random_int(50, 80);
        for ($i = 0; $i < $dotCount; ++$i) {
            $color = imagecolorallocate($image, random_int(0, 255), random_int(0, 255), random_int(0, 255));
            imagesetpixel($image, random_int(0, $width - 1), random_int(0, $height - 1), $color);
        }
    }

    private function renderCharacters($image, string $code, int $width, int $height): void {
        $strlen = min(strlen($code), 8);

        $grid = $this->generateDynamicGrid($strlen, $width, $height);

        for ($i = 0; $i < $strlen; ++$i) {
            $char = $code[$i];
            $color = imagecolorallocate($image, random_int(0, 150), random_int(0, 150), random_int(0, 150));

            $cell = $grid[$i];
            $x_base = $cell['x'];
            $y_base = $cell['y'];

            $safe_offset = random_int(8, 15);

            if ($this->useFreetype && count($this->fonts) > 0) {
                $this->renderFreetypeCharacter($image, $char, $x_base, $y_base, $safe_offset, $color);
            } else {
                $this->renderBuiltinCharacter($image, $char, $x_base, $y_base, $safe_offset, $color);
            }
        }
    }

    private function generateDynamicGrid(int $charCount, int $width, int $height): array {
        $grid = [];
        $margin = 20;
        $usableWidth = $width - (2 * $margin);
        $usableHeight = $height - (2 * $margin);

        if ($charCount <= 3) {
            $stepX = $usableWidth / ($charCount + 1);
            for ($i = 0; $i < $charCount; ++$i) {
                $grid[] = [
                    'x' => (int)($margin + $stepX * ($i + 1)),
                    'y' => (int)($height / 2)
                ];
            }
        } else {
            $topRowCount = (int)ceil($charCount / 2);
            $bottomRowCount = $charCount - $topRowCount;

            $stepXTop = $usableWidth / ($topRowCount + 1);
            $stepXBottom = $usableWidth / ($bottomRowCount + 1);

            for ($i = 0; $i < $topRowCount; ++$i) {
                $grid[] = [
                    'x' => (int)($margin + $stepXTop * ($i + 1)) + random_int(-5, 5),
                    'y' => (int)($height * 0.35) + random_int(-5, 5)
                ];
            }

            for ($i = 0; $i < $bottomRowCount; ++$i) {
                $grid[] = [
                    'x' => (int)($margin + $stepXBottom * ($i + 1)) + random_int(-5, 5),
                    'y' => (int)($height * 0.75) + random_int(-5, 5)
                ];
            }
        }

        return $grid;
    }

    private function renderFreetypeCharacter($image, string $char, int $x_base, int $y_base, int $safe_offset, $color): void {
        $fontSize = (int)(random_int(20, 28) * $this->scale);
        $angle = random_int(-25, 25);
        $fontFile = $this->fonts[array_rand($this->fonts)];

        $x = $x_base + random_int(-$safe_offset, $safe_offset);
        $y = $y_base + random_int(-$safe_offset, $safe_offset);

        $result = imagettftext($image, $fontSize, $angle, $x, $y, $color, $fontFile, $char);
        if ($result === false) {
            $this->renderBuiltinCharacter($image, $char, $x_base, $y_base, $safe_offset, $color);
        }
    }

    private function renderBuiltinCharacter($image, string $char, int $x_base, int $y_base, int $safe_offset, $color): void {
        $font_size = 5;
        $char_width = imagefontwidth($font_size);
        $char_height = imagefontheight($font_size);

        $temp_size = 30;
        $temp_img = imagecreatetruecolor($temp_size, $temp_size);
        if ($temp_img === false) {
            return;
        }

        try {
            $transparent = imagecolorallocatealpha($temp_img, 0, 0, 0, 127);
            imagefill($temp_img, 0, 0, $transparent);

            imagestring($temp_img, $font_size, (int)(($temp_size - $char_width)/2), (int)(($temp_size - $char_height)/2), $char, $color);

            $scaled_size = (int)($temp_size * $this->scale);
            $scaled_img = imagescale($temp_img, $scaled_size, $scaled_size, IMG_NEAREST_NEIGHBOUR);

            if ($scaled_img !== false) {
                $angle = (float)random_int(-25, 25);
                $rotated_img = imagerotate($scaled_img, $angle, $transparent);

                if ($rotated_img !== false) {
                    $x = $x_base - (int)(imagesx($rotated_img) / 2) + random_int(-$safe_offset, $safe_offset);
                    $y = $y_base - (int)(imagesy($rotated_img) / 2) + random_int(-$safe_offset, $safe_offset);

                    imagecopyresampled(
                        $image, $rotated_img, $x, $y, 0, 0,
                        imagesx($rotated_img), imagesy($rotated_img),
                        imagesx($rotated_img), imagesy($rotated_img)
                    );

                    imagedestroy($rotated_img);
                }
                imagedestroy($scaled_img);
            }
        } finally {
            imagedestroy($temp_img);
        }
    }
}
