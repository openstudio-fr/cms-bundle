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

namespace OpenStudio\CmsBundle\Showcase;

use OpenStudio\CmsBundle\Content\Partial\PartialSection;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Content\SectionDefinitionInterface;
use OpenStudio\CmsBundle\Content\Site\SiteComponentSection;
use OpenStudio\CmsBundle\Content\Theme\ThemeComponentSection;
use OpenStudio\CmsBundle\Locale\TranslationDomain;
use OpenStudio\UxShowcaseBundle\Example\PreviewOptions;
use OpenStudio\UxShowcaseBundle\Library\ComponentLibraryInterface;
use OpenStudio\UxShowcaseBundle\Library\ComponentReference;
use OpenStudio\UxShowcaseBundle\Library\ComponentStatus;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The components of the catalogue, as a library of the component showcase (`openstudio/ux-showcase-bundle`).
 *
 * Every section a page may name is listed under the name the catalogue knows it by. What the site put away in CMS >
 * Components and the prototypes (a component made from a page, kept for no other) are hidden: the showcase does not
 * list them, the pages that hold them draw them as before. The groups are the origins of the components.
 *
 * The examples are free ones, the frame of the signed preview of the bundle: see CmsExampleProvider.
 */
final readonly class CmsComponentLibrary implements ComponentLibraryInterface
{
    public const string NAME = 'cms';

    /** What the showcase accepts as the name of a component (`Requirements::COMPONENT` of the showcase, and the subject of the signed preview). */
    public const string NAME_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9_-]*(?::[A-Za-z0-9_-]+)*$/';

    private const int NAME_MAXIMUM_LENGTH = 120;

    public function __construct(
        private SectionCatalog $catalog,
        private CmsExampleProvider $examples,
        private TranslatorInterface $translator,
    ) {
    }

    public function getName(): string
    {
        return self::NAME;
    }

    public function getLabel(): string
    {
        return $this->translator->trans('Pages and sections', [], TranslationDomain::NAME);
    }

    /**
     * @return list<ComponentReference>
     */
    public function getComponents(): array
    {
        $offered = $this->catalog->offered();
        $references = [];

        foreach ($this->catalog->all() as $name => $definition) {
            if (!self::isListable($name)) {
                continue;
            }

            $references[] = new ComponentReference(
                $name,
                $this->group($definition),
                isset($offered[$name]) ? ComponentStatus::Ready : ComponentStatus::Hidden,
                $definition->label(),
            );
        }

        return $references;
    }

    public function getGroups(): array
    {
        return array_map($this->translate(...), CmsComponentGroup::cases());
    }

    public function getExampleProviders(): iterable
    {
        return [$this->examples];
    }

    public function getWrapperTemplate(): ?string
    {
        return null;
    }

    public function getBareTemplate(): ?string
    {
        return null;
    }

    public function getPreviewOptions(): PreviewOptions
    {
        return new PreviewOptions();
    }

    /**
     * Whether the showcase can hold a component of this name: its routes and the address of the signed preview take
     * the same characters, no more.
     */
    public static function isListable(string $name): bool
    {
        return \strlen($name) <= self::NAME_MAXIMUM_LENGTH && 1 === preg_match(self::NAME_PATTERN, $name);
    }

    private function group(SectionDefinitionInterface $definition): string
    {
        return $this->translate(match (true) {
            $definition instanceof ThemeComponentSection => CmsComponentGroup::Theme,
            $definition instanceof PartialSection => CmsComponentGroup::Partials,
            $definition instanceof SiteComponentSection => CmsComponentGroup::Site,
            default => CmsComponentGroup::Sections,
        });
    }

    private function translate(CmsComponentGroup $group): string
    {
        return $this->translator->trans($group->value, [], TranslationDomain::NAME);
    }
}
