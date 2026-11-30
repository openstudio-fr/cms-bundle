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

namespace OpenStudio\CmsBundle\Security;

/**
 * What an editor is called where the screens name who changed a content: the history of the steps, the banner of a
 * draft someone else changed, the ledger of the generations.
 */
interface AdministratorNames
{
    /**
     * The first and last name of the administrator joined, else their login (what the host calls it); null when
     * the id is null or no administrator has it, which a deleted account leaves behind.
     */
    public function displayName(?int $administratorId): ?string;
}
