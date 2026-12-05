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

namespace OpenStudio\CmsBundle\Generation;

/**
 * The sentences that send an editor to the place where the AI of the host is set up: a screen of the shop on Thelia,
 * the configuration of the application (`openstudio_cms.ai`) on Symfony. The core says which; the host says the words.
 */
interface AiSettingsWording
{
    /**
     * The sentence, in English: a key of the translations of the domain `openstudio_cms`, translated by whoever shows it.
     * `CutBelowTheLimit` keeps the parameters `%written%` and `%limit%`.
     */
    public function sentence(AiSettingsSentence $sentence): string;

    /**
     * A phrase of the help pages of the back office, in English: a key of the translations of the domain `openstudio_cms`,
     * translated by whoever shows it.
     */
    public function documentation(AiDocumentationPhrase $phrase): string;
}
