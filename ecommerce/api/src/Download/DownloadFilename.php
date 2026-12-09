<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Download;

/**
 * The name a downloaded file is saved as: the title with the stored file's extension, never the stored path.
 */
final class DownloadFilename
{
    private const int MAX_LENGTH = 150;
    private const string UNSAFE = '/[\x00-\x1F\x7F"\/\\\\:*?<>|\x{2044}\x{2215}\x{FF0F}\x{FF3C}]+/u';

    /**
     * @return array{string, string} the UTF-8 name and its ASCII fallback
     */
    public static function from(string $title, string $path): array
    {
        $name = self::clean(preg_replace(self::UNSAFE, ' ', $title) ?? '');
        $name = '' === $name ? 'download' : mb_substr($name, 0, self::MAX_LENGTH);
        $ascii = preg_replace(self::UNSAFE, ' ', self::transliterate($name)) ?? '';
        $fallback = self::clean(preg_replace('/[^\x20-\x7E]|%/', '', $ascii) ?? '');
        $fallback = '' === $fallback ? 'download' : $fallback;

        $extension = strtolower(pathinfo($path, \PATHINFO_EXTENSION));
        if (1 === preg_match('/\A[a-z0-9]{1,8}\z/', $extension)) {
            $name .= '.' . $extension;
            $fallback .= '.' . $extension;
        }

        return [$name, $fallback];
    }

    private static function clean(string $name): string
    {
        return trim(preg_replace('/\s+/u', ' ', $name) ?? '', ' .');
    }

    private static function transliterate(string $name): string
    {
        $transliterator = \Transliterator::create('Any-Latin; Latin-ASCII');
        $ascii = null === $transliterator ? false : $transliterator->transliterate($name);

        return false === $ascii ? $name : $ascii;
    }
}
