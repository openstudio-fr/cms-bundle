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

namespace OpenStudio\CmsBundle\Symfony\Security;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Security\AdministratorNames;

/**
 * The names of the administrators on a Symfony host: the host keeps no display name, so an administrator is called
 * by the identifier `cms_administrator` holds for them. Read once per id and kept for the life of the service,
 * which is one request: a list of steps costs one query per distinct administrator at most.
 */
final class TableAdministratorNames implements AdministratorNames
{
    /** @var array<int, string|null> */
    private array $read = [];

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function displayName(?int $administratorId): ?string
    {
        if (null === $administratorId) {
            return null;
        }

        if (!\array_key_exists($administratorId, $this->read)) {
            $identifier = $this->connection->fetchOne('SELECT user_identifier FROM '.AdministratorIdentifiers::TABLE.' WHERE id = ?', [$administratorId]);
            $this->read[$administratorId] = false === $identifier ? null : (string) $identifier;
        }

        return $this->read[$administratorId];
    }
}
