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

namespace OpenStudio\CmsBundle\Theme\Place;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Writes a place of the theme: every writer that writes it, in the order of their priority, the fragments
 * concatenated.
 *
 * A writer that throws is logged and skipped, the others still write; in debug the exception goes up, as the renderer
 * of Thelia does.
 */
final readonly class PlaceWriters
{
    /**
     * @param iterable<PlaceWriter> $writers
     */
    public function __construct(
        #[Autowire('%kernel.debug%')]
        private bool $debug,
        private LoggerInterface $logger,
        #[AutowireIterator(PlaceWriter::TAG)]
        private iterable $writers,
    ) {
    }

    /** Whether at least one writer writes into the place. */
    public function writes(string $place): bool
    {
        foreach ($this->writers as $writer) {
            if ($writer->writes($place)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function write(string $place, array $parameters = []): string
    {
        $written = '';

        foreach ($this->writers as $writer) {
            if (!$writer->writes($place)) {
                continue;
            }

            try {
                $written .= $writer->write($place, $parameters);
            } catch (\Throwable $exception) {
                if ($this->debug) {
                    throw $exception;
                }

                $this->logger->error('Writer {writer} of the place "{place}" failed: {message}', [
                    'place' => $place,
                    'writer' => $writer::class,
                    'message' => $exception->getMessage(),
                    'exception' => $exception,
                ]);
            }
        }

        return $written;
    }
}
