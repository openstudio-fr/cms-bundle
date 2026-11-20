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

namespace TheliaCMS\Tests\Contract\Security;

use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\AdministratorAccess;
use OpenStudio\CmsBundle\Security\CmsResources;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

/**
 * The contract of the access port, written once and run with each adapter:
 * a test case of the adapter uses this trait and says how its host signs an
 * administrator in and how a screen sends the token of a write.
 */
trait AdministratorAccessContract
{
    abstract protected function access(): AdministratorAccess;

    /**
     * Signs in a new administrator holding exactly these levels, and gives
     * the identifier the host knows them by.
     *
     * @param array<string, list<AccessLevel>> $grants
     */
    abstract protected function signIn(array $grants): int;

    abstract protected function signOut(): void;

    /** Signs in an administrator of the group the host gives to editors. */
    abstract protected function signInAsEditor(): void;

    /** A write as a screen sends it, with the token of the signed-in session. */
    abstract protected function genuineWrite(): Request;

    /**
     * @return iterable<string, array{string, AccessLevel}>
     */
    public static function rightsAndLevels(): iterable
    {
        foreach (CmsResources::all() as $right) {
            foreach (AccessLevel::cases() as $level) {
                yield $right.' '.$level->value => [$right, $level];
            }
        }
    }

    public function testNobodySignedInHasNoIdentifierAndNoRight(): void
    {
        $this->signOut();

        self::assertFalse($this->access()->isSignedIn());
        self::assertNull($this->access()->administratorId(), 'Nothing is recorded as the author.');
        self::assertSame([], $this->grantedPairs());
    }

    public function testAGroupStartsWithNoAccess(): void
    {
        $this->signIn([]);

        self::assertTrue($this->access()->isSignedIn());
        self::assertSame([], $this->grantedPairs());
    }

    #[DataProvider('rightsAndLevels')]
    public function testEachRightIsGrantedLevelByLevel(string $right, AccessLevel $level): void
    {
        $this->signIn([$right => [$level]]);

        self::assertSame([$right.' '.$level->value], $this->grantedPairs(), 'Only the level granted, on the right granted.');
    }

    public function testTheEditorsHoldEveryRightButSettingsAndCustomCode(): void
    {
        $this->signInAsEditor();

        $expected = [];

        foreach (self::rightsAndLevels() as $name => [$right]) {
            if (!\in_array($right, [CmsResources::SETTINGS, CmsResources::CUSTOM_CODE], true)) {
                $expected[] = $name;
            }
        }

        self::assertSame($expected, $this->grantedPairs());
    }

    public function testTheIdentifierIsTheOneOfTheSignedInAdministrator(): void
    {
        $first = $this->signIn([]);
        self::assertSame($first, $this->access()->administratorId());

        $second = $this->signIn([]);
        self::assertSame($second, $this->access()->administratorId());
        self::assertNotSame($first, $second);
    }

    public function testAWriteWithTheTokenOfTheSessionIsGenuine(): void
    {
        $this->signIn([CmsResources::PAGE => [AccessLevel::View]]);

        self::assertTrue($this->access()->isWriteGenuine($this->genuineWrite()));
    }

    public function testAWriteWithoutTheTokenOrWithAnotherIsNotGenuine(): void
    {
        $this->signIn([CmsResources::PAGE => [AccessLevel::View]]);

        $genuine = $this->genuineWrite();
        $without = $genuine->duplicate(request: []);
        $without->headers->remove('X-CSRF-Token');
        $forged = $genuine->duplicate(request: ['_token' => 'forged']);
        $forged->headers->remove('X-CSRF-Token');

        self::assertFalse($this->access()->isWriteGenuine($without), 'No token.');
        self::assertFalse($this->access()->isWriteGenuine($forged), 'Another token.');
    }

    public function testTheSignInScreenIsToldWhereToSendTheAdministratorBack(): void
    {
        $this->signOut();

        $url = $this->access()->signInUrl(Request::create('/admin/cms/pages?filter=draft'));

        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);

        self::assertContains('/admin/cms/pages?filter=draft', $query, 'The address to come back to, in the query of the sign-in screen.');
    }

    /**
     * @return list<string>
     */
    private function grantedPairs(): array
    {
        $granted = [];

        foreach (self::rightsAndLevels() as $name => [$right, $level]) {
            if ($this->access()->isGranted($right, $level)) {
                $granted[] = $name;
            }
        }

        return $granted;
    }
}
