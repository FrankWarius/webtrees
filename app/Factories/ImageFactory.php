<?php

/**
 * webtrees: online genealogy
 * Copyright (C) 2026 webtrees development team
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

declare(strict_types=1);

namespace Fisharebest\Webtrees\Factories;

use DOMDocument;
use DOMElement;
use ErrorException;
use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\Contracts\ImageFactoryInterface;
use Fisharebest\Webtrees\Enums\ExifOrientation;
use Fisharebest\Webtrees\Enums\ImageOperation;
use Fisharebest\Webtrees\Exceptions\ImageException;
use Fisharebest\Webtrees\MediaFile;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\PhpService;
use Fisharebest\Webtrees\Webtrees;
use GdImage;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\UnableToRetrieveMetadata;
use League\Flysystem\UnableToReadFile;
use RuntimeException;
use Symfony\Component\HttpClient\HttpClient;
use Throwable;

use function basename;
use function file_get_contents;
use function fclose;
use function fopen;
use function imagealphablending;
use function imagebmp;
use function imagecolorallocatealpha;
use function imagecopy;
use function imagecopyresampled;
use function imagecreatefromstring;
use function imagecreatetruecolor;
use function imagefilledrectangle;
use function imageflip;
use function imagegif;
use function imagejpeg;
use function imagepng;
use function imagerotate;
use function imagesavealpha;
use function imagesx;
use function imagesy;
use function imagewebp;
use function implode;
use function in_array;
use function is_array;
use function is_string;
use function libxml_clear_errors;
use function libxml_use_internal_errors;
use function max;
use function min;
use function dns_get_record;
use function filter_var;
use function parse_url;
use function trim;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function preg_replace;
use function round;
use function rewind;
use function str_starts_with;
use function strtolower;
use function fwrite;

use const IMG_FLIP_HORIZONTAL;
use const IMG_FLIP_VERTICAL;
use const LIBXML_NONET;
use const DNS_A;
use const DNS_AAAA;
use const FILTER_FLAG_NO_PRIV_RANGE;
use const FILTER_FLAG_NO_RES_RANGE;
use const FILTER_VALIDATE_IP;
use const PHP_URL_HOST;
use const PHP_URL_SCHEME;

readonly class ImageFactory implements ImageFactoryInterface
{
    // GD does not expose source compression quality, so use stable defaults.
    protected const int IMAGE_QUALITY     = 90;
    protected const int THUMBNAIL_QUALITY = 70;

    protected const string WATERMARK_FILE = 'resources/img/watermark.png';

    // *** Mod 26.12.26: limits for fetching external images (#4840).
    private const int EXTERNAL_TIMEOUT   = 10;
    private const int EXTERNAL_MAX_BYTES = 20 * 1024 * 1024;
    private const int EXTERNAL_REDIRECTS = 3;

    // *** Mod 27.12.26: longest edge of images with a watermark, and how long
    // the result stays in the file cache (as for thumbnails).
    private const int WATERMARK_MAX_SIZE  = 2000;
    private const int WATERMARK_CACHE_TTL = 8640000;

    private const array DANGEROUS_SVG_TAGS = [
        'script',
        'foreignobject',
        'iframe',
        'object',
        'embed',
        'handler',
    ];

    public const array SUPPORTED_FORMATS = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
        'image/tiff' => 'tif',
        'image/bmp'  => 'bmp',
        'image/webp' => 'webp',
    ];

    public function __construct(
        private PhpService $php_service,
    ) {
    }

    public function fileContents(FilesystemOperator $filesystem, string $path): string
    {
        $filename  = basename($path);
        $data      = $this->readFile($filesystem, $path, $filename);
        $mime_type = $this->fileMimeType($filesystem, $path);

        if ($mime_type === 'image/svg+xml') {
            $this->validateSvgFile($data, $filename);
        }

        return $data;
    }

    public function fileMimeType(FilesystemOperator $filesystem, string $path): string
    {
        try {
            return $filesystem->mimeType(path: $path);
        } catch (UnableToRetrieveMetadata $exception) {
            throw new ImageException(
                status_code: HttpStatusCode::NotFound,
                filename: $path,
                error: 'Unable to read MIME type: ' . $exception->getMessage(),
            );
        } catch (FilesystemException $exception) {
            throw new ImageException(
                status_code: HttpStatusCode::NotFound,
                filename: $path,
                error: 'Filesystem error while reading MIME type: ' . $exception->getMessage(),
            );
        }
    }

    public function thumbnailContents(
        FilesystemOperator $filesystem,
        string $path,
        int $width,
        int $height,
        ImageOperation $operation,
    ): string {
        $filename  = basename($path);
        $binary    = $this->readFile($filesystem, $path, $filename);
        $image     = $this->decodeImage(binary: $binary, filename: $filename);
        $image     = $this->autoRotateImage(image: $image, binary: $binary, filename: $filename);
        $image     = $this->resizeImage(image: $image, width: $width, height: $height, operation: $operation, filename: $filename);
        $mime_type = $this->fileMimeType($filesystem, $path);

        return $this->encodeImage(image: $image, mime_type: $mime_type, quality: self::THUMBNAIL_QUALITY);
    }

    public function mediaFileContents(MediaFile $media_file, bool $add_watermark): string
    {
        $filesystem = $media_file->media()->tree()->mediaFilesystem();
        $path       = $media_file->filename();
        $filename   = basename($path);

        if (!$add_watermark || !$media_file->isImage()) {
            return $this->fileContents($filesystem, $path);
        }

        // *** Mod 27.12.26: a large scan with a watermark exceeded the memory limit.
        // Scale down first, then rotate and add the watermark at the small size, so
        // only one copy exists at full size. The result goes into the file cache.
        // The key contains the modification time, so a new version gets a new entry.
        try {
            $last_modified = $filesystem->lastModified(path: $path);
        } catch (FilesystemException | UnableToRetrieveMetadata) {
            $last_modified = 0;
        }

        $cache_key = implode(separator: ':', array: [
            'watermark',
            $media_file->media()->tree()->name(),
            $path,
            (string) $last_modified,
            (string) self::WATERMARK_MAX_SIZE,
        ]);

        return Registry::cache()->file()->remember(
            key: $cache_key,
            closure: function () use ($filesystem, $path, $filename, $media_file): string {
                $binary = $this->readFile($filesystem, $path, $filename);
                $image  = $this->decodeImage(binary: $binary, filename: $filename);

                if (max(imagesx($image), imagesy($image)) > self::WATERMARK_MAX_SIZE) {
                    // The limit is a square, so scaling before rotating gives the same result.
                    $image = $this->resizeImage(
                        image: $image,
                        width: self::WATERMARK_MAX_SIZE,
                        height: self::WATERMARK_MAX_SIZE,
                        operation: ImageOperation::Contain,
                        filename: $filename,
                    );
                }

                $image     = $this->autoRotateImage(image: $image, binary: $binary, filename: $filename);
                $width     = imagesx($image);
                $height    = imagesy($image);
                $watermark = $this->createWatermark(width: $width, height: $height);
                $image     = $this->addWatermark(image: $image, watermark: $watermark);
                $mime_type = $media_file->mimeType();

                return $this->encodeImage(image: $image, mime_type: $mime_type, quality: self::IMAGE_QUALITY);
            },
            ttl: self::WATERMARK_CACHE_TTL,
        );
    }

    public function mediaFileThumbnail(
        MediaFile $media_file,
        int $width,
        int $height,
        ImageOperation $operation,
        bool $add_watermark,
    ): string {
        $filesystem = $media_file->media()->tree()->mediaFilesystem();
        $path       = $media_file->filename();
        $filename   = basename($path);
        // *** Mod 26.12.26: we fetch an external image ourselves, so that the
        // visitor's browser loads the thumbnail from us, not from the third party (#4840).
        $binary     = $media_file->isExternal()
            ? $this->readExternalFile(url: $path, filename: $filename)
            : $this->readFile($filesystem, $path, $filename);
        $image      = $this->decodeImage(binary: $binary, filename: $filename);
        $image      = $this->autoRotateImage(image: $image, binary: $binary, filename: $filename);
        $image      = $this->resizeImage(image: $image, width: $width, height: $height, operation: $operation, filename: $filename);
        $mime_type  = $media_file->mimeType();

        if ($add_watermark) {
            $thumbnail_width  = imagesx($image);
            $thumbnail_height = imagesy($image);
            $watermark        = $this->createWatermark(width: $thumbnail_width, height: $thumbnail_height);
            $image            = $this->addWatermark(image: $image, watermark: $watermark);
        }

        return $this->encodeImage(image: $image, mime_type: $mime_type, quality: self::THUMBNAIL_QUALITY);
    }
    private function createWatermark(int $width, int $height): GdImage
    {
        $this->requireGdExtension();

        $watermark_data = file_get_contents(Webtrees::ROOT_DIR . self::WATERMARK_FILE);

        if (!is_string($watermark_data)) {
            throw new RuntimeException(message: 'Unable to read watermark image: ' . self::WATERMARK_FILE);
        }

        $watermark = $this->decodeImage(binary: $watermark_data, filename: self::WATERMARK_FILE);

        return $this->resizeImage(image: $watermark, width: $width, height: $height, operation: ImageOperation::Contain, filename: self::WATERMARK_FILE);
    }

    private function addWatermark(GdImage $image, GdImage $watermark): GdImage
    {
        $watermark_width  = imagesx($watermark);
        $watermark_height = imagesy($watermark);
        $image_width      = imagesx($image);
        $image_height     = imagesy($image);
        $position_x       = (int) round(($image_width - $watermark_width) / 2);
        $position_y       = (int) round(($image_height - $watermark_height) / 2);

        imagealphablending($image, true);
        imagesavealpha($image, true);
        imagecopy($image, $watermark, $position_x, $position_y, 0, 0, $watermark_width, $watermark_height);

        return $image;
    }

    /**
     * Validate SVG files before they are served. We only allow passive SVG
     * content so files cannot embed script-like behavior.
     */
    private function validateSvgFile(string $data, string $filename): void
    {
        if (!$this->php_service->extensionLoaded(extension: 'dom')) {
            throw new ImageException(
                status_code: HttpStatusCode::InternalServerError,
                filename: $filename,
                error: 'PHP extension ext-dom is not installed',
            );
        }

        if ($this->svgContainsActiveContent(data: $data)) {
            throw new ImageException(
                status_code: HttpStatusCode::Forbidden,
                filename: $filename,
                error: 'SVG contains active content',
            );
        }
    }

    private function readFile(FilesystemOperator $filesystem, string $path, string $filename): string
    {
        try {
            return $filesystem->read(location: $path);
        } catch (UnableToReadFile $exception) {
            throw new ImageException(
                status_code: HttpStatusCode::NotFound,
                filename: $filename,
                error: 'Unable to read file contents: ' . $exception->getMessage(),
            );
        } catch (FilesystemException $exception) {
            throw new ImageException(
                status_code: HttpStatusCode::NotFound,
                filename: $filename,
                error: 'Filesystem error while reading file: ' . $exception->getMessage(),
            );
        }
    }
    /**
     * Determine whether an SVG document contains active content (script elements,
     * event-handler attributes, javascript: URLs) that could execute in a browser.
     * Although we have a content-security-policy to disable scripts, a user may
     * download this file and distribute it, so better to block it.
     */
    /**
     * *** Mod 26.12.26: read an external image (#4840). Only http and https,
     * no private or local addresses (also after a redirect), time and size limits.
     */
    private function readExternalFile(string $url, string $filename): string
    {
        try {
            $client = HttpClient::create();

            for ($redirect = 0; $redirect <= self::EXTERNAL_REDIRECTS; $redirect++) {
                [$host, $address] = $this->externalAddress(url: $url);

                $response = $client->request('GET', $url, [
                    'timeout'       => self::EXTERNAL_TIMEOUT,
                    'max_duration'  => 2 * self::EXTERNAL_TIMEOUT,
                    'max_redirects' => 0,
                    'resolve'       => [$host => $address],
                    'headers'       => [
                        'Accept'     => 'image/*',
                        'User-Agent' => 'webtrees/' . Webtrees::VERSION,
                    ],
                    'on_progress'   => static function (int $downloaded, int $total): void {
                        if ($downloaded > self::EXTERNAL_MAX_BYTES || $total > self::EXTERNAL_MAX_BYTES) {
                            throw new RuntimeException(message: 'Image too large');
                        }
                    },
                ]);

                $status_code  = $response->getStatusCode();
                $redirect_url = $response->getInfo('redirect_url');

                if ($status_code >= 300 && $status_code < 400 && is_string($redirect_url)) {
                    $url = $redirect_url;
                    continue;
                }

                if ($status_code !== 200) {
                    throw new RuntimeException(message: 'HTTP status ' . $status_code);
                }

                $content_type = strtolower($response->getHeaders(false)['content-type'][0] ?? '');

                if (!str_starts_with($content_type, 'image/')) {
                    throw new RuntimeException(message: 'Not an image: ' . $content_type);
                }

                return $response->getContent();
            }

            throw new RuntimeException(message: 'Too many redirects');
        } catch (Throwable $exception) {
            throw new ImageException(
                status_code: HttpStatusCode::NotFound,
                filename: $filename,
                error: 'Unable to read external image: ' . $exception->getMessage(),
            );
        }
    }

    /**
     * *** Mod 26.12.26: host and IP address for an external image (#4840).
     * The request is pinned to the checked address, so DNS cannot switch it.
     *
     * @return array{0:string,1:string}
     */
    private function externalAddress(string $url): array
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host   = trim((string) parse_url($url, PHP_URL_HOST), '[]');

        if (($scheme !== 'http' && $scheme !== 'https') || $host === '') {
            throw new RuntimeException(message: 'Unsupported URL');
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $addresses = [$host];
        } else {
            $ipv4 = [];
            $ipv6 = [];

            foreach (dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $record) {
                if (isset($record['ip'])) {
                    $ipv4[] = $record['ip'];
                } elseif (isset($record['ipv6'])) {
                    $ipv6[] = $record['ipv6'];
                }
            }

            $addresses = [...$ipv4, ...$ipv6];
        }

        if ($addresses === []) {
            throw new RuntimeException(message: 'Unknown host ' . $host);
        }

        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new RuntimeException(message: 'Private or reserved address for ' . $host);
            }
        }

        // IPv4 first: not every server can reach IPv6.
        return [$host, $addresses[0]];
    }

    private function svgContainsActiveContent(string $data): bool
    {
        $previous_error_state = libxml_use_internal_errors(true);

        try {
            $document = new DOMDocument();
            // LIBXML_NONET disables network access so external DTDs and entities
            // cannot be fetched — mitigates XXE/SSRF on malformed payloads.
            $loaded = $document->loadXML($data, LIBXML_NONET);

            if ($loaded === false || !$document->documentElement instanceof DOMElement) {
                // Malformed SVG — treat conservatively and block.
                return true;
            }

            return $this->svgElementIsDangerous($document->documentElement);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous_error_state);
        }
    }

    private function svgElementIsDangerous(DOMElement $element): bool
    {
        if (in_array(strtolower($element->localName), self::DANGEROUS_SVG_TAGS, true)) {
            return true;
        }

        foreach ($element->attributes as $attribute) {
            $name = strtolower($attribute->nodeName);

            // Event-handler attributes such as "onload"
            if (str_starts_with($name, 'on')) {
                return true;
            }

            // Normalize whitespace to catch malformed values that browsers might accept,
            // such as "java\tscript:".
            $value         = (string) $attribute->nodeValue;
            $value_compact = preg_replace('/\s+/', '', $value) ?? '';

            if (str_starts_with(strtolower($value_compact), 'javascript:')) {
                return true;
            }
        }

        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement && $this->svgElementIsDangerous(element: $child)) {
                return true;
            }
        }

        return false;
    }

    private function requireGdExtension(): void
    {
        if (!$this->php_service->extensionLoaded(extension: 'gd')) {
            throw new ImageException(
                status_code: HttpStatusCode::InternalServerError,
                filename: '',
                error: 'PHP extension ext-gd is not installed',
            );
        }
    }

    private function decodeImage(string $binary, string $filename): GdImage
    {
        $this->requireGdExtension();

        $image = imagecreatefromstring($binary);

        if (!$image instanceof GdImage) {
            throw new ImageException(
                status_code: HttpStatusCode::InternalServerError,
                filename: $filename,
                error: 'Unable to decode image',
            );
        }

        return $image;
    }

    private function autoRotateImage(GdImage $image, string $binary, string $filename): GdImage
    {
        if (!$this->php_service->functionExists(function: 'exif_read_data')) {
            return $image;
        }

        $stream = fopen('php://temp', 'r+b');

        if ($stream === false) {
            throw new ImageException(
                status_code: HttpStatusCode::InternalServerError,
                filename: $filename,
                error: 'Unable to read EXIF metadata',
            );
        }

        fwrite($stream, $binary);
        rewind($stream);

        try {
            $metadata = exif_read_data($stream, 'IFD0');
        } catch (ErrorException) {
            return $image;
        } finally {
            fclose($stream);
        }

        if (!is_array($metadata)) {
            return $image;
        }

        $orientation = (int) ($metadata['Orientation'] ?? ExifOrientation::Normal->value);

        $exif_orientation = ExifOrientation::tryFrom($orientation) ?? ExifOrientation::Normal;

        return match ($exif_orientation) {
            ExifOrientation::MirrorHorizontal         => $this->flipImage(image: $image, mode: IMG_FLIP_HORIZONTAL),
            ExifOrientation::Rotate180                => $this->rotateImage(image: $image, angle: 180),
            ExifOrientation::MirrorVertical           => $this->flipImage(image: $image, mode: IMG_FLIP_VERTICAL),
            ExifOrientation::Transpose                => $this->flipImage(image: $this->rotateImage(image: $image, angle: -90), mode: IMG_FLIP_HORIZONTAL),
            ExifOrientation::Rotate90Clockwise        => $this->rotateImage(image: $image, angle: -90),
            ExifOrientation::Transverse               => $this->flipImage(image: $this->rotateImage(image: $image, angle: 90), mode: IMG_FLIP_HORIZONTAL),
            ExifOrientation::Rotate90CounterClockwise => $this->rotateImage(image: $image, angle: 90),
            ExifOrientation::Normal                   => $image,
        };
    }

    private function rotateImage(GdImage $image, int $angle): GdImage
    {
        $rotated = imagerotate($image, $angle, 0);

        if (!$rotated instanceof GdImage) {
            throw new ImageException(
                status_code: HttpStatusCode::InternalServerError,
                filename: '',
                error: 'Unable to rotate image',
            );
        }

        return $rotated;
    }

    private function flipImage(GdImage $image, int $mode): GdImage
    {
        if (!imageflip($image, $mode)) {
            throw new ImageException(
                status_code: HttpStatusCode::InternalServerError,
                filename: '',
                error: 'Unable to flip image',
            );
        }

        return $image;
    }

    private function encodeImage(GdImage $image, string $mime_type, int $quality): string
    {
        $this->requireGdExtension();

        ob_start();

        $written = match ($mime_type) {
            'image/jpeg' => imagejpeg($image, null, $quality),
            'image/png'  => imagepng($image, null, (int) round((100 - $quality) * 9 / 100)),
            'image/gif'  => imagegif($image),
            'image/bmp'  => imagebmp($image),
            'image/webp' => $this->php_service->functionExists(function: 'imagewebp') ? imagewebp($image, null, $quality) : false,
            default      => false,
        };

        if ($written !== true) {
            ob_end_clean();

            throw new ImageException(
                status_code: HttpStatusCode::InternalServerError,
                filename: $mime_type,
                error: 'Unable to encode image',
            );
        }

        $data = ob_get_clean();

        if (!is_string($data)) {
            throw new ImageException(
                status_code: HttpStatusCode::InternalServerError,
                filename: $mime_type,
                error: 'Unable to capture image data',
            );
        }

        return $data;
    }

    private function resizeImage(
        GdImage $image,
        int $width,
        int $height,
        ImageOperation $operation,
        string $filename,
    ): GdImage {
        try {
            return match ($operation) {
                ImageOperation::Crop    => $this->cropToFit(image: $image, width: $width, height: $height),
                ImageOperation::Contain => $this->scaleToFit(image: $image, width: $width, height: $height),
            };
        } catch (RuntimeException $exception) {
            throw new ImageException(
                status_code: HttpStatusCode::InternalServerError,
                filename: $filename,
                error: 'Unable to resize image: ' . $exception->getMessage(),
            );
        }
    }

    private function cropToFit(GdImage $image, int $width, int $height): GdImage
    {
        $source_width  = imagesx($image);
        $source_height = imagesy($image);
        $target_ratio  = $width / $height;
        $source_ratio  = $source_width / $source_height;

        if ($source_ratio > $target_ratio) {
            $crop_height = $source_height;
            $crop_width  = (int) round($crop_height * $target_ratio);
            $source_x    = (int) round(($source_width - $crop_width) / 2);
            $source_y    = 0;
        } else {
            $crop_width  = $source_width;
            $crop_height = (int) round($crop_width / $target_ratio);
            $source_x    = 0;
            $source_y    = (int) round(($source_height - $crop_height) / 2);
        }

        $target = $this->createCanvas(width: $width, height: $height);

        imagecopyresampled($target, $image, 0, 0, $source_x, $source_y, $width, $height, $crop_width, $crop_height);

        return $target;
    }

    private function scaleToFit(GdImage $image, int $width, int $height): GdImage
    {
        $source_width  = imagesx($image);
        $source_height = imagesy($image);
        $scale         = min($width / $source_width, $height / $source_height);
        $target_width  = max(1, (int) round($source_width * $scale));
        $target_height = max(1, (int) round($source_height * $scale));
        $target        = $this->createCanvas(width: $target_width, height: $target_height);

        imagecopyresampled($target, $image, 0, 0, 0, 0, $target_width, $target_height, $source_width, $source_height);

        return $target;
    }

    private function createCanvas(int $width, int $height): GdImage
    {
        $target = imagecreatetruecolor($width, $height);

        if (!$target instanceof GdImage) {
            throw new RuntimeException(message: 'Unable to allocate image canvas.');
        }

        imagealphablending($target, false);
        imagesavealpha($target, true);

        $transparent = imagecolorallocatealpha($target, 0, 0, 0, 127);
        imagefilledrectangle($target, 0, 0, $width, $height, $transparent);

        return $target;
    }
}
