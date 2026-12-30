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

namespace OpenStudio\CmsBundle\Settings;

use OpenStudio\CmsBundle\Settings\Style\StyleChoices;

/**
 * The styles of the site, stored as settings of the module and served as one stylesheet:
 * - the choices made in the back office in the place of the theme (colours, fonts, sizes), which apply to the whole
 *   site, and the version they replaced;
 * - the typography of the content of the CMS, which has no screen: a value of the configuration, or of an older site.
 */
final readonly class SiteStyles
{
    public const string TYPOGRAPHY = 'site_typography';
    public const string CHOICES = 'site_styles';
    public const string PREVIOUS_CHOICES = 'site_styles_previous';

    public function __construct(
        private SettingStore $store,
        private FontStacks $stacks,
        private SiteFonts $fonts,
    ) {
    }

    public function typography(): SiteTypography
    {
        $raw = json_decode($this->store->get(self::TYPOGRAPHY) ?? '', true);

        return SiteTypography::fromArray(\is_array($raw) ? $raw : [], $this->stacks);
    }

    public function saveTypography(SiteTypography $typography): void
    {
        $this->store->set(
            self::TYPOGRAPHY,
            $typography->isEmpty() ? '' : (string) json_encode($typography->toArray()),
        );
    }

    /** What the visitors see. */
    public function choices(): StyleChoices
    {
        return $this->read(self::CHOICES) ?? StyleChoices::none();
    }

    /** What they saw before the last publication, or null when nothing was ever published. */
    public function previousChoices(): ?StyleChoices
    {
        return $this->read(self::PREVIOUS_CHOICES);
    }

    /** Publishing what is online already changes nothing, and keeps the version before. */
    public function publish(StyleChoices $choices): bool
    {
        $online = $this->choices();

        if ($choices->equals($online)) {
            return false;
        }

        $this->write(self::PREVIOUS_CHOICES, $online);
        $this->write(self::CHOICES, $choices);

        return true;
    }

    /** Puts the version before online again. The one it replaces becomes the version before, so a second call undoes this one. */
    public function restorePrevious(): bool
    {
        $previous = $this->previousChoices();

        return null !== $previous && $this->publish($previous);
    }

    /** Whether a stylesheet has anything to say. */
    public function isEmpty(): bool
    {
        return $this->choices()->isEmpty() && $this->typography()->isEmpty();
    }

    /**
     * The uploaded fonts that something writes with, the version before included: it may come back.
     *
     * @return list<string>
     */
    public function fontFilesInUse(): array
    {
        return array_values(array_unique([
            ...$this->choices()->fontFiles(),
            ...($this->previousChoices()?->fontFiles() ?? []),
            ...$this->typography()->fontFiles(),
        ]));
    }

    /**
     * Changes whenever a choice or a font file changes: what the stylesheet
     * address carries so browsers refetch it exactly then, and keep it
     * otherwise.
     */
    public function version(): string
    {
        $choices = $this->store->get(self::CHOICES) ?? '';
        // Without a choice, the address of before: a site that changes nothing sends its visitors nothing new.
        $state = ($this->store->get(self::TYPOGRAPHY) ?? '').'|'.implode(',', $this->fonts->all()).('' === $choices ? '' : '|'.$choices);

        return substr(hash('xxh3', $state), 0, 12);
    }

    private function read(string $name): ?StyleChoices
    {
        $values = json_decode($this->store->get($name) ?? '', true);

        return \is_array($values) ? StyleChoices::fromArray($values, $this->stacks) : null;
    }

    private function write(string $name, StyleChoices $choices): void
    {
        $this->store->set($name, json_encode((object) $choices->values, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES));
    }
}
