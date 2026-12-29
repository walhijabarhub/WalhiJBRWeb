<?php

namespace App\Services\Content;

use Illuminate\Support\Facades\Storage;

/**
 * Picks the link-preview image (og:image / twitter:image) of a page. Crawlers such as
 * WhatsApp and Facebook need an absolute URL and trust the declared size, so the size is
 * read from the file and left out when it is unknown.
 */
class ShareImage
{
    /** Branded 1200x630 card used when a page has no usable image of its own. */
    public const DEFAULT_PATH = 'assets/images/social/share-default.jpg';

    /**
     * @param  string|null  $imageUrl  a value from Content::$image_url (never a document)
     * @return array{url: string, width?: int, height?: int}
     */
    public static function for(?string $imageUrl): array
    {
        if ($imageUrl === null || $imageUrl === '' || str_contains($imageUrl, '..')) {
            return self::default();
        }

        if (preg_match('#^https?://#i', $imageUrl)) {
            return ['url' => $imageUrl];
        }

        $path = ltrim($imageUrl, '/');
        $file = str_starts_with($path, 'storage/')
            ? Storage::disk('public')->path(substr($path, strlen('storage/')))
            : public_path($path);

        return is_file($file) ? self::describe($path, $file) : self::default();
    }

    /** @return array{url: string, width?: int, height?: int} */
    private static function default(): array
    {
        return self::describe(self::DEFAULT_PATH, public_path(self::DEFAULT_PATH));
    }

    /** @return array{url: string, width?: int, height?: int} */
    private static function describe(string $path, string $file): array
    {
        $size = @getimagesize($file);

        return ['url' => asset($path)] + ($size ? ['width' => $size[0], 'height' => $size[1]] : []);
    }
}
