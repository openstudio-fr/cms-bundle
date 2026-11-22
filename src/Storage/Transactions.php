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

namespace OpenStudio\CmsBundle\Storage;

/**
 * One unit of work on the connection of the host, and what has to wait for
 * its end: a cache purge, an activity line, the deletion of a file. Such an
 * effect runs once the outermost run() has committed, never inside it, and
 * never when it rolls back.
 *
 * "Outermost" counts the units opened here. A transaction the code of an
 * adapter opened on the connection itself is not seen: an effect asked inside
 * it runs at the end of the run() it holds. The integration tests of a host,
 * each inside a transaction, read "after the commit" the same way.
 */
final class Transactions
{
    private int $depth = 0;

    /** @var list<callable(): void> */
    private array $effects = [];

    public function __construct(
        private readonly TransactionBoundary $boundary,
    ) {
    }

    /**
     * Runs the work in one transaction and gives what it returned. A failure
     * rolls the whole unit back, effects asked in it included, and goes on
     * up unchanged. A run inside a run joins it.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function run(callable $work): mixed
    {
        $this->boundary->begin();
        ++$this->depth;

        try {
            $result = $work();
        } catch (\Throwable $throwable) {
            --$this->depth;

            if (0 === $this->depth) {
                $this->effects = [];
            }

            $this->boundary->rollBack();

            throw $throwable;
        }

        --$this->depth;

        try {
            $this->boundary->commit();
        } catch (\Throwable $throwable) {
            if (0 === $this->depth) {
                $this->effects = [];
            }

            throw $throwable;
        }

        if (0 === $this->depth) {
            $this->runEffects();
        }

        return $result;
    }

    /**
     * Runs the effect once the unit of work in progress has committed, after
     * the effects asked before it; at once when no unit is open.
     *
     * @param callable(): void $effect
     */
    public function afterCommit(callable $effect): void
    {
        if (0 === $this->depth) {
            $effect();

            return;
        }

        $this->effects[] = $effect;
    }

    private function runEffects(): void
    {
        while ([] !== $this->effects) {
            $effect = array_shift($this->effects);
            $effect();
        }
    }
}
