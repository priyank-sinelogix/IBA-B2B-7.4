<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;

/**
 * Turns one source image into the lightweight WebP variants the library
 * actually serves, and keeps the original on the private disk.
 *
 *   thumb   — grid thumbnails (≈400px)
 *   preview — shown when a customer opens one design (≈1000px)
 *   original — never public; admin-only download
 *
 * File names are an HMAC of the code, not the code itself, so the public URL
 * of a restricted or exclusive design cannot be guessed from its print code.
 */
class DesignImageService
{
    const THUMB_PX = 400;
    const PREVIEW_PX = 1000;
    const THUMB_QUALITY = 76;
    const PREVIEW_QUALITY = 82;

    const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    public static function token(string $kind, string $code): string
    {
        return substr(hash_hmac('sha256', $kind.'|'.$code, (string) config('app.key')), 0, 24);
    }

    public static function supportsWebp(): bool
    {
        return function_exists('imagewebp') && function_exists('imagecreatefromwebp');
    }

    /**
     * @return array{thumb:string,preview:string,colour_family:?string}  relative paths on the public disk
     */
    public function makeVariants(string $absPath, string $kind, string $code, int $maxPixels = 60000000, ?string $folder = null): array
    {
        if (! self::supportsWebp()) {
            throw new DesignImageException('This server\'s PHP GD library has no WebP support.');
        }

        $source = $this->load($absPath, $maxPixels);
        $folder = $folder ?: $kind.'s';
        $token = self::token($kind, $code);
        $shard = substr($token, 0, 2);

        $images = [$source];
        try {
            $preview = $images[] = $this->resize($source, self::PREVIEW_PX);
            $thumb = $images[] = $this->resize($preview, self::THUMB_PX);

            $previewPath = "design-library/{$folder}/previews/{$shard}/{$token}.webp";
            $thumbPath = "design-library/{$folder}/thumbs/{$shard}/{$token}.webp";

            $disk = Storage::disk('public');
            $disk->put($previewPath, $this->encode($preview, self::PREVIEW_QUALITY));
            $disk->put($thumbPath, $this->encode($thumb, self::THUMB_QUALITY));

            $family = $this->detectColourFamily($thumb);
        } finally {
            foreach ($images as $image) {
                imagedestroy($image);
            }
        }

        return ['thumb' => $thumbPath, 'preview' => $previewPath, 'colour_family' => $family];
    }

    /** Copies the untouched source to the private disk and returns its relative path. */
    public function storeOriginal(string $absPath, string $kind, string $code, string $extension): string
    {
        $token = self::token($kind, $code);
        $extension = strtolower($extension);
        $path = "design-library/originals/{$kind}s/".substr($token, 0, 2)."/{$token}.{$extension}";

        $handle = fopen($absPath, 'rb');
        try {
            Storage::disk('local')->put($path, $handle);
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }

        return $path;
    }

    public function deleteFiles(?string ...$publicPaths): void
    {
        $paths = array_filter($publicPaths);
        if ($paths) {
            Storage::disk('public')->delete($paths);
        }
    }

    public function deleteOriginal(?string $path): void
    {
        if ($path) {
            Storage::disk('local')->delete($path);
        }
    }

    /** Cheap pre-flight (no pixel decode): is this a readable image we can handle? */
    public function inspect(string $absPath, int $maxPixels = 60000000): array
    {
        $info = @getimagesize($absPath);
        if (! $info) {
            throw new DesignImageException('Not a readable image file.');
        }
        if (! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
            throw new DesignImageException('Unsupported image format (JPG, PNG, WebP or GIF only).');
        }
        if ($info[0] * $info[1] > $maxPixels) {
            throw new DesignImageException(sprintf('Image is too large (%d x %d px, limit %d megapixels).', $info[0], $info[1], (int) ($maxPixels / 1000000)));
        }

        return ['width' => $info[0], 'height' => $info[1], 'type' => $info[2]];
    }

    private function load(string $absPath, int $maxPixels)
    {
        $info = $this->inspect($absPath, $maxPixels);
        $this->ensureMemory($info['width'] * $info['height'] * 6);

        switch ($info['type']) {
            case IMAGETYPE_JPEG:
                $image = @imagecreatefromjpeg($absPath);
                break;
            case IMAGETYPE_PNG:
                $image = @imagecreatefrompng($absPath);
                break;
            case IMAGETYPE_WEBP:
                $image = @imagecreatefromwebp($absPath);
                break;
            default:
                $image = @imagecreatefromgif($absPath);
        }

        if (! $image) {
            throw new DesignImageException('The image could not be decoded (corrupt file?).');
        }

        return $image;
    }

    private function ensureMemory(int $bytesNeeded): void
    {
        $limit = ini_get('memory_limit');
        if ($limit === '-1') {
            return;
        }
        $limitBytes = $this->toBytes($limit);
        $wanted = memory_get_usage(true) + $bytesNeeded + 64 * 1024 * 1024;
        if ($wanted > $limitBytes) {
            @ini_set('memory_limit', (string) $wanted);
            if ($this->toBytes(ini_get('memory_limit')) < $wanted) {
                throw new DesignImageException('Not enough server memory to process this image — try a smaller file.');
            }
        }
    }

    private function toBytes(string $value): int
    {
        $value = trim($value);
        $unit = strtolower(substr($value, -1));
        $number = (int) $value;

        switch ($unit) {
            case 'g':
                return $number * 1024 * 1024 * 1024;
            case 'm':
                return $number * 1024 * 1024;
            case 'k':
                return $number * 1024;
            default:
                return $number;
        }
    }

    /** Scales so the longest side is at most $maxSide (never upscales); keeps transparency. */
    private function resize($source, int $maxSide)
    {
        $w = imagesx($source);
        $h = imagesy($source);
        $ratio = min(1, $maxSide / max($w, $h));
        $newW = max(1, (int) round($w * $ratio));
        $newH = max(1, (int) round($h * $ratio));

        $dst = imagecreatetruecolor($newW, $newH);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 255, 255, 255, 127));
        imagecopyresampled($dst, $source, 0, 0, 0, 0, $newW, $newH, $w, $h);

        return $dst;
    }

    private function encode($image, int $quality): string
    {
        ob_start();
        imagewebp($image, null, $quality);

        return (string) ob_get_clean();
    }

    /**
     * Best-guess colour family from the most common hue in a tiny copy of the
     * image. Neutrals (white/black/grey) only win when the print has hardly
     * any colour, so a floral on a white ground is still called by its flowers.
     * It is only a starting point — admins can correct it.
     */
    public function detectColourFamily($image): ?string
    {
        $size = 24;
        $small = imagecreatetruecolor($size, $size);
        imagecopyresampled($small, $image, 0, 0, 0, 0, $size, $size, imagesx($image), imagesy($image));

        $counts = [];
        $total = 0;
        for ($x = 0; $x < $size; $x++) {
            for ($y = 0; $y < $size; $y++) {
                $rgba = imagecolorat($small, $x, $y);
                if ((($rgba >> 24) & 0x7F) > 100) {
                    continue; // mostly transparent
                }
                $family = $this->familyForRgb(($rgba >> 16) & 0xFF, ($rgba >> 8) & 0xFF, $rgba & 0xFF);
                $counts[$family] = ($counts[$family] ?? 0) + 1;
                $total++;
            }
        }
        imagedestroy($small);

        if ($total === 0) {
            return null;
        }

        $neutral = ['Black & White', 'Neutral'];
        $chromatic = array_diff_key($counts, array_flip($neutral));
        if ($chromatic && array_sum($chromatic) / $total >= 0.2) {
            arsort($chromatic);

            return (string) key($chromatic);
        }

        arsort($counts);

        return (string) key($counts);
    }

    private function familyForRgb(int $r, int $g, int $b): string
    {
        $r1 = $r / 255;
        $g1 = $g / 255;
        $b1 = $b / 255;
        $max = max($r1, $g1, $b1);
        $min = min($r1, $g1, $b1);
        $l = ($max + $min) / 2;
        $delta = $max - $min;

        if ($l < 0.15 || $l > 0.9) {
            return 'Black & White';
        }
        $s = $delta == 0 ? 0 : $delta / (1 - abs(2 * $l - 1));
        if ($s < 0.15) {
            return 'Neutral';
        }

        if ($max == $r1) {
            $h = 60 * fmod((($g1 - $b1) / $delta), 6);
        } elseif ($max == $g1) {
            $h = 60 * ((($b1 - $r1) / $delta) + 2);
        } else {
            $h = 60 * ((($r1 - $g1) / $delta) + 4);
        }
        if ($h < 0) {
            $h += 360;
        }

        if ($h >= 345 || $h < 15) {
            return $l > 0.72 ? 'Pink' : 'Red';
        }
        if ($h < 40) {
            return $l < 0.4 ? 'Brown' : 'Orange';
        }
        if ($h < 70) {
            return $l < 0.35 ? 'Brown' : 'Yellow';
        }
        if ($h < 170) {
            return 'Green';
        }
        if ($h < 260) {
            return 'Blue';
        }
        if ($h < 330) {
            return 'Purple';
        }

        return 'Pink';
    }
}
