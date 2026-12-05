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

namespace OpenStudio\CmsBundle\Tests\Contract\Generation;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\KeptPrompts;

/**
 * The contract of the question the ledger asks the usage log of the host: which of its lines still keep their prompt,
 * and for how many days the host keeps one.
 */
trait KeptPromptsContract
{
    /** The port as the host wires it. */
    abstract protected function keptPrompts(): KeptPrompts;

    /** A line of the log of the host, keeping this prompt or none: its id. */
    abstract protected function hostLogged(?string $prompt): int;

    /** An id no line of the log has. */
    abstract protected function missingLogId(): int;

    /** The days the host says it keeps a prompt, as its configuration gives them. */
    abstract protected function hostRetentionDays(): int;

    public function testOnlyTheLinesThatStillKeepAPromptAreKept(): void
    {
        $kept = $this->hostLogged('The prompt of a call.');
        $emptied = $this->hostLogged(null);
        $gone = $this->missingLogId();

        $answer = $this->keptPrompts()->keptAmong([$kept, $emptied, $gone]);

        self::assertSame([$kept], $answer, 'An emptied line and a line that is gone keep nothing.');
    }

    public function testEveryLineGivenIsAnsweredWhateverTheirNumber(): void
    {
        $ids = [];

        for ($line = 0; $line < 3; ++$line) {
            $ids[] = $this->hostLogged('Prompt '.$line);
        }

        $answer = $this->keptPrompts()->keptAmong([...$ids, $ids[0]]);
        sort($answer);

        self::assertSame($ids, $answer, 'Each line once, even named twice.');
        self::assertSame([], $this->keptPrompts()->keptAmong([]), 'No line asked, none kept.');
    }

    public function testTheDaysAreTheOnesOfTheHost(): void
    {
        self::assertGreaterThanOrEqual(1, $this->keptPrompts()->retentionDays());
        self::assertSame($this->hostRetentionDays(), $this->keptPrompts()->retentionDays());
    }
}
