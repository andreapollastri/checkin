<?php

namespace App\Branding;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * The picture of the sign-in page, from the upload to the file Checkin serves.
 *
 * An upload is never served as it arrived. It must be a JPEG, PNG or WebP by its content (not by
 * its name), of a sane size; it is then drawn again and saved as a new file, so whatever travelled
 * with it — the position of a camera, a comment, something hidden after the pixels — stays behind.
 * SVG is refused: it is a document that can carry scripts, not a picture.
 */
final class BrandImage
{
    /** What may be stored and served. */
    public const array MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    public const int MAX_KILOBYTES = 5120;

    public const int MIN_WIDTH = 600;

    public const int MIN_HEIGHT = 400;

    public const int MAX_SIDE = 8000;

    /** The longer side of the stored picture: enough for a panel on a large screen at 2×. */
    public const int TARGET_SIDE = 2400;

    private const string DIRECTORY = 'branding';

    /**
     * The validation rules of the upload field.
     *
     * @return list<string>
     */
    public static function rules(): array
    {
        return [
            'nullable',
            'file',
            'max:'.self::MAX_KILOBYTES,
            'mimes:jpg,jpeg,png,webp',
            'mimetypes:'.implode(',', self::MIMES),
            'dimensions:min_width='.self::MIN_WIDTH.',min_height='.self::MIN_HEIGHT.',max_width='.self::MAX_SIDE.',max_height='.self::MAX_SIDE,
        ];
    }

    /**
     * Stores the picture and returns what the settings keep about it.
     *
     * @return array{path: string, mime: string, hash: string}
     */
    public static function store(UploadedFile $upload): array
    {
        $source = $upload->getRealPath();
        $info = $source === false ? false : @getimagesize($source);

        if ($source === false || $info === false || ! in_array($info['mime'], self::MIMES, true)) {
            throw new RuntimeException('The file is not a JPEG, PNG or WebP picture.');
        }

        [$contents, $mime] = self::redraw($source, $info['mime'], $info[0], $info[1]);

        $hash = substr(hash('sha256', $contents), 0, 32);
        $path = self::DIRECTORY.'/sign-in-'.$hash.'.'.self::extension($mime);

        if (! Storage::disk(Branding::DISK)->put($path, $contents)) {
            throw new RuntimeException('The picture could not be saved.');
        }

        return ['path' => $path, 'mime' => $mime, 'hash' => $hash];
    }

    /**
     * Removes a stored picture; a path outside the branding folder is left alone.
     */
    public static function delete(?string $path): void
    {
        if (is_string($path) && preg_match('~^'.self::DIRECTORY.'/sign-in-[a-f0-9]{32}\.(jpg|png|webp)$~', $path) === 1) {
            Storage::disk(Branding::DISK)->delete($path);
        }
    }

    public static function extension(string $mime): string
    {
        return match ($mime) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };
    }

    /**
     * Whether pictures can be drawn again here (the GD extension, with the formats accepted).
     */
    public static function canRedraw(): bool
    {
        return function_exists('imagecreatetruecolor') && function_exists('imagecreatefromjpeg')
            && function_exists('imagecreatefrompng') && function_exists('imagecreatefromwebp') && function_exists('imagewebp');
    }

    /**
     * The picture drawn again, no larger than TARGET_SIDE, as WebP. Without GD the bytes are kept as
     * they are — their type was checked from the content, and they are served with that type only.
     *
     * @return array{string, string}
     */
    private static function redraw(string $source, string $mime, int $width, int $height): array
    {
        if (! self::canRedraw()) {
            return [(string) file_get_contents($source), $mime];
        }

        $image = match ($mime) {
            'image/png' => @imagecreatefrompng($source),
            'image/webp' => @imagecreatefromwebp($source),
            default => @imagecreatefromjpeg($source),
        };

        if ($image === false) {
            throw new RuntimeException('The picture could not be read.');
        }

        $scale = min(1.0, self::TARGET_SIDE / max($width, $height));
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);

        if ($canvas === false) {
            throw new RuntimeException('The picture could not be drawn.');
        }

        // A dark ground under transparent pictures: the panel is dark.
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 9, 9, 11));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        ob_start();
        $written = imagewebp($canvas, null, 86);
        $contents = (string) ob_get_clean();

        if (! $written || $contents === '') {
            throw new RuntimeException('The picture could not be saved.');
        }

        return [$contents, 'image/webp'];
    }
}
