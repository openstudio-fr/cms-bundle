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

namespace OpenStudio\CmsBundle\ImportExport\Archive;

/**
 * The files of one run of an import: where they come from, whether they are kept or only checked, and those written on
 * the disk so far, which no transaction takes back.
 */
final class ReceivedFiles
{
    /** The first id given to an image a simulation does not store: above any a library reaches. */
    private const int FIRST_PRETENDED_ID = 2_000_000_000;

    /** @var array<string, int> */
    private array $pretended = [];

    /** @var list<string> */
    private array $mediaPaths = [];

    /** @var list<string> */
    private array $documentNames = [];

    /** @var list<string> */
    private array $fontNames = [];

    public function __construct(
        public readonly ?SiteArchive $archive,
        public readonly bool $simulated,
    ) {
        $archive?->startOver();
    }

    /** The id that stands for an image of this content in a simulation, null when none was given. */
    public function pretendedImage(string $sha256): ?int
    {
        return $this->pretended[$sha256] ?? null;
    }

    public function pretendImage(string $sha256): int
    {
        return $this->pretended[$sha256] ??= self::FIRST_PRETENDED_ID + \count($this->pretended);
    }

    public function wroteMedia(string $path): void
    {
        $this->mediaPaths[] = $path;
    }

    public function wroteDocument(string $name): void
    {
        $this->documentNames[] = $name;
    }

    public function wroteFont(string $name): void
    {
        $this->fontNames[] = $name;
    }

    /**
     * @return list<string>
     */
    public function fontNames(): array
    {
        return $this->fontNames;
    }

    /**
     * @return list<string>
     */
    public function mediaPaths(): array
    {
        return $this->mediaPaths;
    }

    /**
     * @return list<string>
     */
    public function documentNames(): array
    {
        return $this->documentNames;
    }

    /** The rows are committed: the files are theirs, whatever fails next. */
    public function settle(): void
    {
        $this->mediaPaths = [];
        $this->documentNames = [];
        $this->fontNames = [];
    }
}
