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

namespace TheliaCMS\Tests\Unit\Locale;

use OpenStudio\CmsBundle\Locale\TranslationDomain;
use PHPUnit\Framework\TestCase;
use TheliaCMS\TheliaCMS;

/**
 * Thelia finds the translation files of the module under `TheliaCMS::DOMAIN_NAME`;
 * the core writes the same domain by its own constant.
 */
final class TranslationDomainTest extends TestCase
{
    public function testTheCoreDomainIsTheOneThePortReadsTheTranslationFilesUnder(): void
    {
        self::assertSame(TheliaCMS::DOMAIN_NAME, TranslationDomain::NAME);
        self::assertSame('theliacms', TranslationDomain::NAME);
    }
}
