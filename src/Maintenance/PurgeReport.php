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

namespace OpenStudio\CmsBundle\Maintenance;

/**
 * What one purge let go of, or would have in a dry run.
 */
final readonly class PurgeReport
{
    /**
     * @param string $subject what the purge works on, as the report of the maintenance names it
     * @param string $done    the verb of a run (`deleted`, `emptied`)
     * @param string $planned the verb of a dry run (`to delete`, `to empty`)
     */
    public function __construct(
        public string $subject,
        public int $count,
        public bool $dryRun,
        public string $done = 'deleted',
        public string $planned = 'to delete',
    ) {
    }

    /** The line of the report of the maintenance, in the markup of the console. */
    public function line(): string
    {
        return \sprintf('<comment>%s:</comment> <info>%d %s</info>', $this->subject, $this->count, $this->dryRun ? $this->planned : $this->done);
    }
}
