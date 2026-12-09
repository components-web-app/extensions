<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Download;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Silverback\EcommerceBundle\Download\DownloadFilename;
use Symfony\Component\HttpFoundation\HeaderUtils;

class DownloadFilenameTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function titles(): iterable
    {
        yield 'a fraction that transliterates to a slash' => ['Half ½ price', 'Half ½ price.pdf', 'Half 1 2 price.pdf'];
        yield 'a fraction slash' => ['Either⁄Or', 'Either Or.pdf', 'Either Or.pdf'];
        yield 'a division slash' => ['Either∕Or', 'Either Or.pdf', 'Either Or.pdf'];
        yield 'a fullwidth solidus' => ['Either／Or', 'Either Or.pdf', 'Either Or.pdf'];
        yield 'a fullwidth reverse solidus' => ['Either＼Or', 'Either Or.pdf', 'Either Or.pdf'];
        yield 'plain slashes' => ['Either/Or\\Both', 'Either Or Both.pdf', 'Either Or Both.pdf'];
        yield 'accents' => ['Café', 'Café.pdf', 'Cafe.pdf'];
    }

    #[DataProvider('titles')]
    public function test_the_name_and_its_fallback_never_hold_a_path_separator(string $title, string $name, string $fallback): void
    {
        $filenames = DownloadFilename::from($title, 'ebooks/book.pdf');

        self::assertSame([$name, $fallback], $filenames);
        self::assertNotSame('', HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, ...$filenames));
    }
}
