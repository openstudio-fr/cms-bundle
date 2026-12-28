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

namespace OpenStudio\CmsBundle\Settings\Admin;

/**
 * What the settings screen and the content screen know of the generator of their host: whether there is one (its card is drawn and its
 * settings saved only then), why it cannot serve, and where its own settings are.
 */
interface GeneratorSettingsHost
{
    public function hasGenerator(): bool;

    /**
     * The sentences saying why the generator cannot serve, translated; empty when everything is available.
     *
     * @return list<string>
     */
    public function unavailableReasons(): array;

    /** The address of the AI settings of the host, null when it has none or when the administrator may not open them. */
    public function settingsAddress(): ?string;
}
