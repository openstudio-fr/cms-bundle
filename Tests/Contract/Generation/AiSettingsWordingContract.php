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

namespace TheliaCMS\Tests\Contract\Generation;

use OpenStudio\CmsBundle\Generation\AiSettingsSentence;
use OpenStudio\CmsBundle\Generation\AiSettingsWording;
use OpenStudio\CmsBundle\Generation\ReferenceFileRefusal;

/**
 * Where the AI of the host is set up, as the screens and the refusals of the generator say it: a sentence for every
 * case, in English, a key the translations of the module hold in English and in French, which sends to the place of
 * this host and never to the place of another.
 */
trait AiSettingsWordingContract
{
    abstract protected function wording(): AiSettingsWording;

    /** What every sentence that sends somewhere names: the place where this host sets up its AI. */
    abstract protected function placeOfTheAi(): string;

    /** The place of another host, which no sentence of this one names. */
    abstract protected function placeOfAnotherHost(): string;

    /**
     * The catalogues the sentences are translated by on this host.
     *
     * @return array<string, array<string, string>> the messages, by locale
     */
    abstract protected function catalogues(): array;

    public function testEveryCaseHasASentenceOfItsOwnHost(): void
    {
        foreach (AiSettingsSentence::cases() as $case) {
            $sentence = $this->wording()->sentence($case);

            self::assertNotSame('', trim($sentence), $case->name);
            self::assertStringNotContainsString($this->placeOfAnotherHost(), $sentence, $case->name.' names another host.');
        }
    }

    public function testEverySentenceThatSendsSomewhereNamesThePlaceOfThisHost(): void
    {
        $sending = array_filter(AiSettingsSentence::cases(), static fn (AiSettingsSentence $case): bool => !\in_array($case, [AiSettingsSentence::OpenTheSettings, AiSettingsSentence::GeneratedPageSentenceHelp], true));

        self::assertCount(\count(AiSettingsSentence::cases()) - 2, $sending);

        foreach ($sending as $case) {
            self::assertStringContainsString($this->placeOfTheAi(), $this->wording()->sentence($case), $case->name);
        }
    }

    public function testAJudgeLeftOutIsToldWhereThisHostTurnsItBackOn(): void
    {
        self::assertSame($this->wording()->sentence(AiSettingsSentence::JudgeLeftOutOfPages), ReferenceFileRefusal::JudgeLeftOut->told($this->wording()));
        self::assertSame($this->wording()->sentence(AiSettingsSentence::JudgeLeftOutOfComponents), ReferenceFileRefusal::JudgeLeftOutOfComponents->told($this->wording()));
        self::assertSame(ReferenceFileRefusal::Format->message(), ReferenceFileRefusal::Format->told($this->wording()));
    }

    public function testTheCutBelowTheLimitKeepsBothNumbersToFillIn(): void
    {
        $sentence = $this->wording()->sentence(AiSettingsSentence::CutBelowTheLimit);

        self::assertStringContainsString('%written%', $sentence);
        self::assertStringContainsString('%limit%', $sentence);
    }

    public function testEverySentenceIsTranslatedInEveryCatalogueOfTheHost(): void
    {
        self::assertNotEmpty($this->catalogues());

        foreach ($this->catalogues() as $locale => $messages) {
            foreach (AiSettingsSentence::cases() as $case) {
                $sentence = $this->wording()->sentence($case);

                self::assertArrayHasKey($sentence, $messages, $locale.': '.$case->name);

                if ('en_US' !== $locale) {
                    self::assertNotSame($sentence, $messages[$sentence], $locale.', translated: '.$case->name);
                }

                foreach (['%written%', '%limit%'] as $placeholder) {
                    self::assertSame(str_contains($sentence, $placeholder), str_contains($messages[$sentence], $placeholder), $locale.' keeps '.$placeholder.': '.$case->name);
                }
            }
        }
    }
}
