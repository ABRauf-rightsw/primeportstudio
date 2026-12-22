<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ImageStore
{
    public const RULE = 'nullable|file|max:12288|mimes:jpeg,jpg,png,webp|dimensions:max_width=9000,max_height=9000';

    private function encode(UploadedFile $file, int $limit, string $field): string
    {
        $path = $file->getRealPath();
        [$w,$h,$type] = getimagesize($path);
        if ($w * $h > 24000000) {
            throw ValidationException::withMessages([$field => 'Choose a photo under 24 megapixels.']);
        }
        $image = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
            default => false
        };
        if (! $image) {
            throw ValidationException::withMessages([$field => 'Use a readable JPEG, PNG or WebP image.']);
        }
        if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $orientation = @exif_read_data($path)['Orientation'] ?? 1;
            if (in_array($orientation, [2, 4, 5, 7])) {
                imageflip($image, IMG_FLIP_HORIZONTAL);
            }
            $angle = match ($orientation) {
                3,4 => 180,5,8 => 90,6,7 => -90,default => 0
            };
            if ($angle) {
                $image = imagerotate($image, $angle, 0);
            }
        }
        $w = imagesx($image);
        $h = imagesy($image);
        $target = $limit <= 384 ? 28000 : 160000;
        do {
            $ratio = min(1, $limit / max($w, $h));
            $x = max(1, (int) round($w * $ratio));
            $y = max(1, (int) round($h * $ratio));
            $out = imagecreatetruecolor($x, $y);
            imagealphablending($out, false);
            imagesavealpha($out, true);
            imagecopyresampled($out, $image, 0, 0, 0, 0, $x, $y, $w, $h);
            foreach ([66, 52, 42] as $quality) {
                ob_start();
                try {
                    $ok = imagewebp($out, null, $quality);
                    $bytes = ob_get_contents();
                } finally {
                    ob_end_clean();
                }
                if (! $ok || ! $bytes) {
                    throw new \RuntimeException('Image conversion failed.');
                }
                if (strlen($bytes) <= $target) {
                    break 2;
                }
            }
            $limit = (int) ($limit * 0.76);
        } while ($limit >= 128);
        $key = 'images/'.Str::uuid().'.webp';
        if (! Storage::disk('local')->put($key, $bytes)) {
            throw new \RuntimeException('Could not store image.');
        }

        return $key;
    }

    public function save(Model $record, string $field, ?UploadedFile $file, bool $remove = false): void
    {
        $new = $file ? $this->encode($file, $field === 'avatar' ? 384 : 1600, $field) : null;
        try {
            $old = DB::transaction(function () use ($record, $field, $new, $remove) {
                $old = null;
                if ($new || $remove) {
                    if ($record->exists) {
                        $old = $record->newQuery()->lockForUpdate()->findOrFail($record->getKey())->getAttribute($field);
                    }
                    $record->setAttribute($field, $new);
                }
                $record->saveOrFail();

                return $old;
            });
        } catch (\Throwable $e) {
            $this->discard($new);
            throw $e;
        }
        $this->discard($old);
    }

    public function discard(?string $path): void
    {
        if ($path && str_starts_with($path, 'images/')) {
            Storage::disk('local')->delete($path);
        }
    }

    public function response(?string $path, bool $private = true)
    {
        $disk = Storage::disk('local');
        abort_unless($path && str_starts_with($path, 'images/') && $disk->exists($path), 404);

        return response()->file($disk->path($path), ['Content-Type' => 'image/webp', 'Cache-Control' => $private ? 'private, no-store' : 'public, max-age=86400']);
    }
}
