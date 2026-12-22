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

namespace OpenStudio\CmsBundle\Tests\Unit\Generation;

use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Content\SectionDefinitionInterface;
use OpenStudio\CmsBundle\Content\Theme\ThemeSections;
use OpenStudio\CmsBundle\Generation\Admin\SectionChoices;
use OpenStudio\CmsBundle\Tests\Support\FakeSection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;

/**
 * An editor reads the name of a component in the language of the back
 * office, also when the component belongs to the theme: its name and its line
 * come out of the `theliacms` catalogue of the site.
 */
final class SectionChoicesTest extends TestCase
{
    public function testTheDialogTranslatesTheNameAndTheLineOfAComponentOfTheTheme(): void
    {
        $choices = $this->choices([
            'Fake' => 'Faux bloc',
            'A heading at a level, for tests.' => 'Un titre à un niveau, pour les tests.',
        ]);

        $choice = $choices->groups()[0]['choices'][0];

        self::assertSame(FakeSection::NAME, $choice['name']);
        self::assertSame('Faux bloc', $choice['label']);
        self::assertSame('Un titre à un niveau, pour les tests.', $choice['summary']);
    }

    public function testTheColumnOfTheSectionsTranslatesTheNameOfAComponentOfTheTheme(): void
    {
        self::assertSame('Faux bloc', $this->choices(['Fake' => 'Faux bloc'])->label(FakeSection::NAME, 'Fake'));
    }

    public function testTheNameOfAComponentWithoutKeyStaysAsTheThemeSpellsIt(): void
    {
        $choices = $this->choices([]);

        self::assertSame('Fake', $choices->groups()[0]['choices'][0]['label']);
        self::assertSame('Fake', $choices->label(FakeSection::NAME, 'Fake'));
    }

    public function testTheComponentsOfTheModuleStillUseTheirOwnWords(): void
    {
        self::assertSame('Texte libre', $this->choices(['Free text' => 'Texte libre'])->label('cms:richtext', 'RichText'));
    }

    public function testEveryComponentFlexyOpensIsWordedInFrench(): void
    {
        $names = ThemeSections::declaredIn([\dirname(__DIR__, 2).'/Fixtures/theme-components'])->components;
        $definitions = array_map($this->componentNamed(...), $names);
        /** @var array<string, string> $french */
        $french = require \dirname(__DIR__, 3).'/translations/openstudio_cms.fr_FR.php';
        $translator = new Translator('fr_FR');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', $french, 'fr_FR', 'openstudio_cms');

        $unworded = [];
        $listed = 0;

        foreach ((new SectionChoices(new SectionCatalog($definitions), $translator))->groups() as $group) {
            foreach ($group['choices'] as $choice) {
                ++$listed;

                // Words the module does not have leave those of the component, untranslated.
                if (!\in_array($choice['label'], $french, true) || !\in_array($choice['summary'], $french, true)) {
                    $unworded[] = $choice['name'];
                }
            }
        }

        self::assertNotSame([], $names);
        self::assertSame(\count($names), $listed);
        self::assertSame([], $unworded);
    }

    public function testItIsTheTranslatorServiceThatIsInjected(): void
    {
        $parameter = (new \ReflectionMethod(SectionChoices::class, '__construct'))->getParameters()[1];
        $attributes = $parameter->getAttributes(Autowire::class);

        self::assertSame('translator', $parameter->getName());
        self::assertCount(1, $attributes);
        self::assertSame('translator', (string) $attributes[0]->newInstance()->value);
    }

    private function componentNamed(string $name): SectionDefinitionInterface
    {
        $component = $this->createStub(SectionDefinitionInterface::class);
        $component->method('name')->willReturn($name);
        $component->method('label')->willReturn($name.' (label of the theme)');
        $component->method('description')->willReturn($name.' (description of the theme)');

        return $component;
    }

    /**
     * @param array<string, string> $theliacms the catalogue of the theme, in French
     */
    private function choices(array $theliacms): SectionChoices
    {
        $translator = new Translator('fr_FR');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', $theliacms, 'fr_FR', 'openstudio_cms');

        return new SectionChoices(new SectionCatalog([new FakeSection()]), $translator);
    }
}
