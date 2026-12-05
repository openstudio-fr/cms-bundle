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

namespace OpenStudio\CmsBundle\Tests\Unit\Security;

use OpenStudio\CmsBundle\Security\AdministratorNames;
use OpenStudio\CmsBundle\Tests\Contract\Security\AdministratorNamesContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryAdministratorNames;
use PHPUnit\Framework\TestCase;

/**
 * The double the unit tests of the core use holds to the contract of the port, as the adapters do.
 */
final class InMemoryAdministratorNamesTest extends TestCase
{
    use AdministratorNamesContract;

    private InMemoryAdministratorNames $names;

    private int $last = 0;

    protected function setUp(): void
    {
        $this->names = new InMemoryAdministratorNames();
    }

    protected function names(): AdministratorNames
    {
        return $this->names;
    }

    protected function administratorCalled(string $login, string $firstName, string $lastName): array
    {
        $this->names->add(++$this->last, $login, $firstName, $lastName);

        return ['id' => $this->last, 'name' => '' === trim($firstName.' '.$lastName) ? $login : trim($firstName.' '.$lastName)];
    }
}
