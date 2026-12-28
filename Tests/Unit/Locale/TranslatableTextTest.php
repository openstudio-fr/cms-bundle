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

namespace OpenStudio\CmsBundle\Tests\Unit\Locale;

use OpenStudio\CmsBundle\Locale\TranslatableText;
use OpenStudio\CmsBundle\Locale\TranslationDomain;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;

final class TranslatableTextTest extends TestCase
{
    public function testATextKeptAsAnArrayIsTranslatedLater(): void
    {
        $text = TranslatableText::of('%s was left out (%d): %s', TranslatableText::of('The page "%s"', '100 % coton'), 3, TranslatableText::sentences(['Too long.', TranslatableText::of('Wrong %s.', 'code')]));

        $kept = json_decode(json_encode($text->toArray(), \JSON_THROW_ON_ERROR), true, 512, \JSON_THROW_ON_ERROR);
        $read = TranslatableText::fromArray($kept);

        self::assertSame('The page "100 % coton" was left out (3): Too long. Wrong code.', (string) $read);
        self::assertSame('Mise de côté (« 100 % coton » 3) : Trop long. Code invalide : code.', $read->trans($this->french([
            '%s was left out (%d): %s' => 'Mise de côté (%s %d) : %s',
            'The page "%s"' => '« %s »',
            'Too long.' => 'Trop long.',
            'Wrong %s.' => 'Code invalide : %s.',
        ])));
    }

    public function testOneSentenceAloneIsThatSentence(): void
    {
        $text = TranslatableText::of('Wrong %s.', 'code');

        self::assertSame($text, TranslatableText::sentences([$text]));
        self::assertSame('At most 100 %.', (string) TranslatableText::sentences(['At most 100 %.']));
        self::assertSame('', (string) TranslatableText::sentences([]));
    }

    /**
     * @param array<string, string> $catalogue
     */
    private function french(array $catalogue): Translator
    {
        $translator = new Translator('fr_FR');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', $catalogue, 'fr_FR', TranslationDomain::NAME);

        return $translator;
    }
}
