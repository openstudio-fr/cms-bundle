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

namespace OpenStudio\CmsBundle\Tests\Contract\Security;

use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\AdministratorAccess;
use OpenStudio\CmsBundle\Security\CmsResources;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

/**
 * The contract of the access port, written once and run with each adapter:
 * a test case of the adapter uses this trait and says how its host signs an
 * administrator in.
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

    /** Signs back in the administrator known by this identifier, as a new session would. */
    abstract protected function signInAgain(int $administratorId): void;

    abstract protected function signOut(): void;

    /** Signs in an administrator of the group the host gives to editors. */
    abstract protected function signInAsEditor(): void;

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
            if (!\in_array($right, [CmsResources::SETTINGS, CmsResources::CUSTOM_CODE, CmsResources::TRANSFER, CmsResources::STYLES], true)) {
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

    public function testTheSameAdministratorKeepsTheirIdentifier(): void
    {
        $id = $this->signIn([]);
        $this->signIn([]);
        $this->signOut();

        $this->signInAgain($id);

        self::assertSame($id, $this->access()->administratorId(), 'What they wrote before stays theirs.');
    }

    public function testTheIdentifierIsAPositiveInteger(): void
    {
        $this->signIn([]);

        self::assertGreaterThan(0, $this->access()->administratorId(), 'It goes into the created_by and updated_by columns.');
    }

    public function testAWriteWithTheTokenHandedToTheScreensIsGenuine(): void
    {
        $this->signIn([CmsResources::PAGE => [AccessLevel::View]]);

        self::assertTrue($this->access()->isWriteGenuine($this->write(body: ['_token' => $this->access()->writeToken()])), 'In the body, as a form posts it.');
        self::assertTrue($this->access()->isWriteGenuine($this->write(headers: ['X-CSRF-Token' => $this->access()->writeToken()])), 'In the header, as a script sends it.');
    }

    public function testATokenHandedEarlierInTheSessionStaysGenuine(): void
    {
        $this->signIn([CmsResources::PAGE => [AccessLevel::View]]);

        // The value may differ from one hand-out to the next (Symfony masks it
        // each time); what holds is that each one keeps writing.
        $first = $this->access()->writeToken();
        $this->access()->writeToken();

        self::assertTrue($this->access()->isWriteGenuine($this->write(body: ['_token' => $first])), 'The first screen still writes after a second one opened.');
    }

    public function testAWriteWithoutTheTokenOrWithAnotherIsNotGenuine(): void
    {
        $this->signIn([CmsResources::PAGE => [AccessLevel::View]]);
        $this->access()->writeToken();

        self::assertFalse($this->access()->isWriteGenuine($this->write()), 'No token.');
        self::assertFalse($this->access()->isWriteGenuine($this->write(body: ['_token' => 'forged'])), 'Another token in the body.');
        self::assertFalse($this->access()->isWriteGenuine($this->write(headers: ['X-CSRF-Token' => 'forged'])), 'Another token in the header.');
    }

    public function testTheSignInScreenIsToldWhereToSendTheAdministratorBack(): void
    {
        $this->signOut();

        $url = $this->access()->signInUrl(Request::create('/admin/cms/pages?filter=draft'));

        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);

        self::assertContains('/admin/cms/pages?filter=draft', $query, 'The address to come back to, in the query of the sign-in screen.');
    }

    /**
     * @param array<string, string> $body
     * @param array<string, string> $headers
     */
    private function write(array $body = [], array $headers = []): Request
    {
        $request = Request::create('/admin/cms/pages/1', 'POST', $body);

        foreach ($headers as $name => $value) {
            $request->headers->set($name, $value);
        }

        return $request;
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
