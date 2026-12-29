<?php

namespace App\Branding;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;

/**
 * The pictures of Administration → Branding — the one of the sign-in page, the logo, the logo for
 * the dark theme and the icon of the browser tab — from the upload to the file Checkin serves.
 *
 * An upload is never served as it arrived. It must be a JPEG, PNG or WebP by its content (not by
 * its name), of a sane size; it is then drawn again and saved as a new file, so whatever travelled
 * with it — the position of a camera, a comment, something hidden after the pixels — stays behind.
 * SVG and ICO are refused: the first is a document that can carry scripts, the second a container
 * nobody needs any more.
 */
final class BrandImage
{
    /** Beside the sign-in form. */
    public const string SIGN_IN = 'sign-in';

    /** At the top of every page, in place of the padlock. */
    public const string LOGO = 'logo';

    /** The same, where the page is dark. */
    public const string LOGO_DARK = 'logo-dark';

    /** The icon of the browser tab and of the home screen. */
    public const string FAVICON = 'favicon';

    /** What may be stored and served. */
    public const array MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    /** The picture of the sign-in page: its limits by name, for the pages that state them. */
    public const int MAX_KILOBYTES = 5120;

    public const int MIN_WIDTH = 600;

    public const int MIN_HEIGHT = 400;

    public const int MAX_SIDE = 8000;

    /** The longer side of the stored picture: enough for a panel on a large screen at 2×. */
    public const int TARGET_SIDE = 2400;

    /** A logo at least this many times as wide as it is tall carries the name: none is written beside it. */
    public const float WIDE = 2.0;

    private const string DIRECTORY = 'branding';

    /**
     * What each picture must be, and what it becomes.
     *
     *  - setting: where App\Branding\Branding keeps it;
     *  - kilobytes, min: the largest upload, and its smallest width × height;
     *  - box: the largest width × height that is stored;
     *  - opaque: drawn on a dark ground and stored as WebP — otherwise as PNG, transparency kept;
     *  - square: centred on a transparent square, as an icon must be.
     *
     * @var array<string, array{setting: string, kilobytes: int, min: array{int, int}, box: array{int, int}, opaque: bool, square: bool}>
     */
    private const array KINDS = [
        self::SIGN_IN => ['setting' => 'brand.image', 'kilobytes' => self::MAX_KILOBYTES, 'min' => [self::MIN_WIDTH, self::MIN_HEIGHT], 'box' => [self::TARGET_SIDE, self::TARGET_SIDE], 'opaque' => true, 'square' => false],
        self::LOGO => ['setting' => 'brand.logo', 'kilobytes' => 1024, 'min' => [32, 32], 'box' => [800, 200], 'opaque' => false, 'square' => false],
        self::LOGO_DARK => ['setting' => 'brand.logo_dark', 'kilobytes' => 1024, 'min' => [32, 32], 'box' => [800, 200], 'opaque' => false, 'square' => false],
        self::FAVICON => ['setting' => 'brand.favicon', 'kilobytes' => 512, 'min' => [48, 48], 'box' => [256, 256], 'opaque' => false, 'square' => true],
    ];

    /**
     * @return list<string>
     */
    public static function kinds(): array
    {
        return array_keys(self::KINDS);
    }

    public static function isKind(mixed $kind): bool
    {
        return is_string($kind) && isset(self::KINDS[$kind]);
    }

    /**
     * The key of the settings that keeps a picture.
     */
    public static function setting(string $kind): string
    {
        return self::kind($kind)['setting'];
    }

    /**
     * What an upload may be, for the pages that say it.
     *
     * @return array{megabytes: float|int, width: int, height: int}
     */
    public static function limits(string $kind): array
    {
        $limits = self::kind($kind);
        $megabytes = $limits['kilobytes'] / 1024;

        return ['megabytes' => $megabytes === floor($megabytes) ? (int) $megabytes : $megabytes, 'width' => $limits['min'][0], 'height' => $limits['min'][1]];
    }

    /**
     * The validation rules of an upload field.
     *
     * @return list<string>
     */
    public static function rules(string $kind = self::SIGN_IN): array
    {
        $limits = self::kind($kind);

        return [
            'nullable',
            'file',
            'max:'.$limits['kilobytes'],
            'mimes:jpg,jpeg,png,webp',
            'mimetypes:'.implode(',', self::MIMES),
            'dimensions:min_width='.$limits['min'][0].',min_height='.$limits['min'][1].',max_width='.self::MAX_SIDE.',max_height='.self::MAX_SIDE,
        ];
    }

    /**
     * Stores the picture and returns what the settings keep about it.
     *
     * @return array{path: string, mime: string, hash: string, width: int, height: int}
     */
    public static function store(UploadedFile $upload, string $kind = self::SIGN_IN): array
    {
        $limits = self::kind($kind);
        $source = $upload->getRealPath();
        $info = $source === false ? false : @getimagesize($source);

        if ($source === false || $info === false || ! in_array($info['mime'], self::MIMES, true)) {
            throw new RuntimeException('The file is not a JPEG, PNG or WebP picture.');
        }

        [$contents, $mime, $width, $height] = self::redraw($source, $info['mime'], $info[0], $info[1], $limits);

        $hash = substr(hash('sha256', $contents), 0, 32);
        $path = self::DIRECTORY.'/'.$kind.'-'.$hash.'.'.self::extension($mime);

        if (! Storage::disk(Branding::DISK)->put($path, $contents)) {
            throw new RuntimeException('The picture could not be saved.');
        }

        return ['path' => $path, 'mime' => $mime, 'hash' => $hash, 'width' => $width, 'height' => $height];
    }

    /**
     * Removes a stored picture; a path outside the branding folder is left alone.
     */
    public static function delete(?string $path): void
    {
        $kinds = implode('|', array_map(fn (string $kind): string => preg_quote($kind, '~'), self::kinds()));

        if (is_string($path) && preg_match('~^'.self::DIRECTORY.'/(?:'.$kinds.')-[a-f0-9]{32}\.(jpg|png|webp)$~', $path) === 1) {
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
            && function_exists('imagecreatefrompng') && function_exists('imagecreatefromwebp')
            && function_exists('imagewebp') && function_exists('imagepng');
    }

    /**
     * @return array{setting: string, kilobytes: int, min: array{int, int}, box: array{int, int}, opaque: bool, square: bool}
     */
    private static function kind(string $kind): array
    {
        return self::KINDS[$kind] ?? throw new InvalidArgumentException('Not a picture of the branding: '.$kind);
    }

    /**
     * The picture drawn again, no larger than the box of its kind: WebP on a dark ground for the
     * sign-in page, PNG with its transparency for a logo or an icon. Without GD the bytes are kept
     * as they are — their type was checked from the content, and they are served with that type only.
     *
     * @param  array{setting: string, kilobytes: int, min: array{int, int}, box: array{int, int}, opaque: bool, square: bool}  $limits
     * @return array{string, string, int, int} the bytes, their type, the width and the height
     */
    private static function redraw(string $source, string $mime, int $width, int $height, array $limits): array
    {
        if (! self::canRedraw()) {
            return [(string) file_get_contents($source), $mime, $width, $height];
        }

        $image = match ($mime) {
            'image/png' => @imagecreatefrompng($source),
            'image/webp' => @imagecreatefromwebp($source),
            default => @imagecreatefromjpeg($source),
        };

        if ($image === false) {
            throw new RuntimeException('The picture could not be read.');
        }

        // A palette has one transparent colour, not an alpha channel: it is copied as true colour.
        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        $scale = min(1.0, $limits['box'][0] / $width, $limits['box'][1] / $height);
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        // An icon is a square: the picture is centred on one, with nothing around it.
        $canvasWidth = $limits['square'] ? max($targetWidth, $targetHeight) : $targetWidth;
        $canvasHeight = $limits['square'] ? max($targetWidth, $targetHeight) : $targetHeight;

        $canvas = imagecreatetruecolor($canvasWidth, $canvasHeight);

        if ($canvas === false) {
            throw new RuntimeException('The picture could not be drawn.');
        }

        if ($limits['opaque']) {
            // A dark ground under transparent pictures: the panel is dark.
            imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 9, 9, 11));
        } else {
            // Nothing under a logo: what was transparent stays transparent.
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            imagefill($canvas, 0, 0, (int) imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        }

        imagecopyresampled($canvas, $image, intdiv($canvasWidth - $targetWidth, 2), intdiv($canvasHeight - $targetHeight, 2), 0, 0, $targetWidth, $targetHeight, $width, $height);

        ob_start();
        $written = $limits['opaque'] ? imagewebp($canvas, null, 86) : imagepng($canvas, null, 9);
        $contents = (string) ob_get_clean();

        if (! $written || $contents === '') {
            throw new RuntimeException('The picture could not be saved.');
        }

        return [$contents, $limits['opaque'] ? 'image/webp' : 'image/png', $canvasWidth, $canvasHeight];
    }
}
