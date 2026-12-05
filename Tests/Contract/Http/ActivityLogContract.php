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

namespace OpenStudio\CmsBundle\Tests\Contract\Http;

use OpenStudio\CmsBundle\Http\Admin\ActivityLog;
use OpenStudio\CmsBundle\Security\CmsResources;

/**
 * What every activity log holds, whatever the host writes it into (Thelia: the system log of the back office,
 * Symfony: the PSR-3 logger of the application, the double: a list).
 */
trait ActivityLogContract
{
    abstract protected function activityLog(): ActivityLog;

    /** A request is being served and an administrator is signed in. */
    abstract protected function inARequest(): void;

    /** Nobody asked: a command, the installer. */
    abstract protected function outsideARequest(): void;

    /**
     * What the host holds since the test began, oldest first.
     *
     * @return list<array{action: string, resource: string, objectId: int, message: string, administrator: string}>
     */
    abstract protected function recorded(): array;

    /** How the host names the signed-in administrator in an entry. */
    abstract protected function administratorSignedIn(): string;

    public function testAnEntryCarriesTheActionTheResourceTheObjectTheMessageAndTheAdministrator(): void
    {
        $this->inARequest();

        $this->activityLog()->record('UPDATE', 7, 'Menu "Footer" renamed', CmsResources::MENU);

        self::assertSame([
            ['action' => 'UPDATE', 'resource' => CmsResources::MENU, 'objectId' => 7, 'message' => 'Menu "Footer" renamed', 'administrator' => $this->administratorSignedIn()],
        ], $this->recorded());
    }

    public function testAnEntryIsFiledUnderThePagesUnlessToldOtherwise(): void
    {
        $this->inARequest();

        $this->activityLog()->record('CREATE', 3, 'Tag "Recette" added');

        self::assertSame(CmsResources::PAGE, $this->recorded()[0]['resource'] ?? null);
    }

    public function testEntriesAreKeptInTheOrderTheyWereWritten(): void
    {
        $this->inARequest();

        $this->activityLog()->record('CREATE', 1, 'first');
        $this->activityLog()->record('DELETE', 2, 'second');

        self::assertSame(['first', 'second'], array_column($this->recorded(), 'message'));
        self::assertSame(['CREATE', 'DELETE'], array_column($this->recorded(), 'action'));
        self::assertSame([1, 2], array_column($this->recorded(), 'objectId'));
    }

    public function testNothingIsWrittenOutsideARequest(): void
    {
        $this->outsideARequest();

        $this->activityLog()->record('CREATE', 1, 'from a command');

        self::assertSame([], $this->recorded());
    }
}
