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

namespace OpenStudio\CmsBundle\Tests\Contract\Storage;

use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Page\Document\PageDocuments;
use OpenStudio\CmsBundle\Storage\Transactions;

/**
 * The contract of the unit of work of a host, written once and run with each
 * adapter: one transaction on the connection the host shares, holding the
 * tables of the module and the addresses of the pages, and the effects that
 * wait for its commit.
 *
 * The test case runs outside any transaction of its own: a commit has to be
 * one, seen from another connection.
 *
 * Left out: a failure inside a nested run that the outer work catches. The
 * connection of Thelia (Propel) then fails the outer commit, that of a Symfony
 * application (DBAL, savepoints) commits the outer work without the inner one.
 */
trait TransactionsContract
{
    abstract protected function transactions(): Transactions;

    /** The storage of the documents of the host, on the connection of the unit of work. */
    abstract protected function documents(): PageDocuments;

    /** The addresses of the host, on the same connection. */
    abstract protected function addresses(): PageAddresses;

    /** A page of the host a document may be attached to. */
    abstract protected function aPage(): int;

    /** Whether a connection other than the one of the unit of work sees the document. */
    abstract protected function seenFromAnotherConnection(int $documentId): bool;

    public function testARunGivesWhatTheWorkReturned(): void
    {
        self::assertSame(['done' => 42], $this->transactions()->run(static fn (): array => ['done' => 42]));
    }

    public function testWhatARunWroteIsSeenFromAnotherConnectionOnlyOnceItCommitted(): void
    {
        $page = $this->aPage();
        $seenInside = null;

        $id = $this->transactions()->run(function () use ($page, &$seenInside): int {
            $id = $this->aDocument($page);
            $seenInside = $this->seenFromAnotherConnection($id);

            return $id;
        });

        self::assertFalse($seenInside, 'Not committed while the work runs.');
        self::assertTrue($this->seenFromAnotherConnection($id), 'Committed once the run returned.');
    }

    public function testAFailureTakesBackWhatTheWorkWroteAndGoesOnUpUnchanged(): void
    {
        $page = $this->aPage();
        $failure = new \RuntimeException('The work failed.');
        $id = null;
        $caught = null;

        try {
            $this->transactions()->run(function () use ($page, $failure, &$id): never {
                $id = $this->aDocument($page);

                throw $failure;
            });
        } catch (\RuntimeException $exception) {
            $caught = $exception;
        }

        self::assertSame($failure, $caught);
        self::assertIsInt($id);
        self::assertNull($this->documents()->find($id));
    }

    public function testADocumentAndAnAddressWrittenInOneUnitGoTogetherWhenItFails(): void
    {
        $page = $this->aPage();
        $id = null;

        try {
            $this->transactions()->run(function () use ($page, &$id): never {
                $id = $this->aDocument($page);
                $this->addresses()->write($page, 'fr_FR', 'unit-of-work-'.$page);

                throw new \RuntimeException('Cut in the middle of the save.');
            });
        } catch (\RuntimeException) {
        }

        self::assertIsInt($id);
        self::assertNull($this->documents()->find($id));
        self::assertNull($this->addresses()->current($page, 'fr_FR'));
    }

    public function testARunInsideARunJoinsIt(): void
    {
        $page = $this->aPage();
        $id = null;

        try {
            $this->transactions()->run(function () use ($page, &$id): never {
                $id = $this->transactions()->run(fn (): int => $this->aDocument($page));

                throw new \RuntimeException('The outer work failed after the inner one returned.');
            });
        } catch (\RuntimeException) {
        }

        self::assertIsInt($id);
        self::assertNull($this->documents()->find($id));
    }

    public function testAnEffectWaitsForTheCommitOfTheUnit(): void
    {
        $page = $this->aPage();
        $log = [];
        $seenByTheEffect = null;

        $this->transactions()->run(function () use ($page, &$log, &$seenByTheEffect): void {
            $id = $this->aDocument($page);
            $this->transactions()->afterCommit(function () use ($id, &$log, &$seenByTheEffect): void {
                $log[] = 'effect';
                $seenByTheEffect = $this->seenFromAnotherConnection($id);
            });
            $log[] = 'work';
        });

        self::assertSame(['work', 'effect'], $log);
        self::assertTrue($seenByTheEffect, 'The effect runs once the unit is committed.');
    }

    public function testAnEffectAskedInANestedRunWaitsForTheOutermost(): void
    {
        $log = [];

        $this->transactions()->run(function () use (&$log): void {
            $this->transactions()->run(function () use (&$log): void {
                $this->transactions()->afterCommit(static function () use (&$log): void {
                    $log[] = 'effect';
                });
            });
            $log[] = 'outer work after the inner run';
        });

        self::assertSame(['outer work after the inner run', 'effect'], $log);
    }

    public function testEffectsRunInTheOrderTheyWereAsked(): void
    {
        $log = [];

        $this->transactions()->run(function () use (&$log): void {
            foreach (['first', 'second', 'third'] as $name) {
                $this->transactions()->afterCommit(static function () use ($name, &$log): void {
                    $log[] = $name;
                });
            }
        });

        self::assertSame(['first', 'second', 'third'], $log);
    }

    public function testAnEffectOfAFailedUnitNeverRunsNorDoesItWaitForTheNextOne(): void
    {
        $log = [];

        try {
            $this->transactions()->run(function () use (&$log): never {
                $this->transactions()->afterCommit(static function () use (&$log): void {
                    $log[] = 'effect of the failed unit';
                });

                throw new \RuntimeException('Rolled back.');
            });
        } catch (\RuntimeException) {
        }

        $this->transactions()->run(static fn (): null => null);

        self::assertSame([], $log);
    }

    public function testAnEffectAskedOutsideAnyUnitRunsAtOnce(): void
    {
        $log = [];

        $this->transactions()->afterCommit(static function () use (&$log): void {
            $log[] = 'effect';
        });

        self::assertSame(['effect'], $log);
    }

    private function aDocument(int $page): int
    {
        return $this->documents()->add($page, 'unit-'.bin2hex(random_bytes(6)).'.pdf', 'unit.pdf', 'application/pdf', 10, 1);
    }
}
