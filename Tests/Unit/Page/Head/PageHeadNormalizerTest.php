<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace OpenStudio\CmsBundle\Tests\Unit\Page\Head;

use OpenStudio\CmsBundle\Page\Head\PageHead;
use OpenStudio\CmsBundle\Page\Head\PageHeadAlternate;
use OpenStudio\CmsBundle\Page\Head\PageHeadCrumb;
use OpenStudio\CmsBundle\Page\Head\PageHeadNormalizer;
use PHPUnit\Framework\TestCase;

final class PageHeadNormalizerTest extends TestCase
{
    public function testEveryPublicPropertyOfTheHeadIsInTheJsonUnderItsOwnName(): void
    {
        $normalized = (new PageHeadNormalizer())->normalize($this->head());

        $names = array_map(static fn (\ReflectionProperty $property): string => $property->getName(), (new \ReflectionClass(PageHead::class))->getProperties(\ReflectionProperty::IS_PUBLIC));

        self::assertSame($names, array_keys($normalized), 'A property added to the head must be written in the normalizer.');
    }

    public function testTheValuesAreThoseOfTheHeadAndTheListsArePlainArrays(): void
    {
        $normalized = (new PageHeadNormalizer())->normalize($this->head());

        self::assertSame(12, $normalized['pageId']);
        self::assertSame('fr_FR', $normalized['locale']);
        self::assertSame('fr', $normalized['languageCode']);
        self::assertSame('Titre', $normalized['title']);
        self::assertSame('Description', $normalized['description']);
        self::assertSame('noindex', $normalized['metaRobots']);
        self::assertSame('noindex, nofollow', $normalized['robotsHeader']);
        self::assertSame('https://example.test/titre', $normalized['canonical']);
        self::assertTrue($normalized['canonicalIsDefault']);
        self::assertSame([['locale' => 'fr_FR', 'hreflang' => 'fr-FR', 'url' => 'https://example.test/titre'], ['locale' => 'en_US', 'hreflang' => 'en-US', 'url' => 'https://example.test/title']], $normalized['alternates']);
        self::assertSame('https://example.test/titre', $normalized['xDefault']);
        self::assertSame('Partage', $normalized['shareTitle']);
        self::assertSame('Partage description', $normalized['shareDescription']);
        self::assertSame('https://example.test/image.jpg', $normalized['shareImage']);
        self::assertSame('article', $normalized['shareType']);
        self::assertSame('summary', $normalized['twitterCard']);
        self::assertSame('Site', $normalized['siteName']);
        self::assertSame(['@type' => 'WebPage'], $normalized['structuredData']);
        self::assertSame([['url' => 'https://example.test/parent', 'title' => 'Parent'], ['url' => 'https://example.test/titre', 'title' => 'Titre']], $normalized['breadcrumb']);
        self::assertTrue($normalized['standIn']);
    }

    private function head(): PageHead
    {
        return new PageHead(
            pageId: 12,
            locale: 'fr_FR',
            languageCode: 'fr',
            title: 'Titre',
            description: 'Description',
            metaRobots: 'noindex',
            robotsHeader: 'noindex, nofollow',
            canonical: 'https://example.test/titre',
            canonicalIsDefault: true,
            alternates: [new PageHeadAlternate('fr_FR', 'fr-FR', 'https://example.test/titre'), new PageHeadAlternate('en_US', 'en-US', 'https://example.test/title')],
            xDefault: 'https://example.test/titre',
            shareTitle: 'Partage',
            shareDescription: 'Partage description',
            shareImage: 'https://example.test/image.jpg',
            shareType: 'article',
            twitterCard: 'summary',
            siteName: 'Site',
            structuredData: ['@type' => 'WebPage'],
            breadcrumb: [new PageHeadCrumb('https://example.test/parent', 'Parent'), new PageHeadCrumb('https://example.test/titre', 'Titre')],
            standIn: true,
        );
    }
}
