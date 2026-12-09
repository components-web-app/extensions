<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\Docs;

use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;

class ApiDocsTest extends FunctionalTestCase
{
    public function test_the_docs_describe_the_sites_product_class_not_the_abstract_product(): void
    {
        $docs = static::createClient()->request('GET', '/docs.jsonld', ['headers' => ['Accept' => 'application/ld+json']]);

        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('AbstractProduct', $docs->getContent());
        self::assertStringContainsString('"#Product"', $docs->getContent());
    }
}
