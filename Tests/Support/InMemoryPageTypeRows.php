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

namespace OpenStudio\CmsBundle\Tests\Support;

use OpenStudio\CmsBundle\Page\Storage\PageTypeDescription;
use OpenStudio\CmsBundle\Page\Storage\PageTypeRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPageType;
use OpenStudio\CmsBundle\Storage\StoredTime;

/**
 * The page types in memory, for the unit tests of the code that reads or writes them: it holds to
 * PageTypeRowsContract as the adapters do.
 */
final class InMemoryPageTypeRows implements PageTypeRows
{
    private int $last = 0;

    /** @var array<int, array{code: string, brief: ?string, tone: ?string, audience: ?string, instructions: ?string, fields: ?string, appliesTo: ?string, titles: array<string, ?string>, descriptions: array<string, ?string>, dates: array{string, string}}> */
    private array $types = [];

    /**
     * @return array{string, string}
     */
    public function dates(int $id): array
    {
        return $this->types[$id]['dates'];
    }

    public function textRows(int $id): int
    {
        return \count($this->types[$id]['titles'] ?? []);
    }

    public function codes(): array
    {
        return array_map(fn (int $id): string => $this->types[$id]['code'], $this->ids());
    }

    public function has(string $code): bool
    {
        return null !== $this->idOf($code);
    }

    public function type(string $code): ?StoredPageType
    {
        $id = $this->idOf($code);

        return null === $id ? null : $this->stored($id);
    }

    public function types(): array
    {
        return array_map($this->stored(...), $this->ids());
    }

    public function fieldsOf(string $code): ?string
    {
        $id = $this->idOf($code);

        return null === $id ? null : $this->types[$id]['fields'];
    }

    public function add(string $code): ?int
    {
        if ($this->has($code)) {
            return null;
        }

        return $this->insert($code);
    }

    public function describe(string $code, string $locale, ?string $title, ?string $description, PageTypeDescription $values): int
    {
        $id = $this->idOf($code) ?? $this->insert($code);
        $type = &$this->types[$id];
        $type['brief'] = $values->brief;
        $type['tone'] = $values->briefTone;
        $type['audience'] = $values->briefAudience;
        $type['instructions'] = $values->instructions;

        if (null !== $values->fields) {
            $type['fields'] = $values->fields;
        }

        $type['titles'][$locale] = $title;
        $type['descriptions'][$locale] = $description;
        $type['dates'][1] = StoredTime::now();

        return $id;
    }

    public function writeFields(string $code, ?string $fields): int
    {
        $id = $this->idOf($code) ?? $this->insert($code);
        $this->types[$id]['fields'] = $fields;
        $this->types[$id]['dates'][1] = StoredTime::now();

        return $id;
    }

    public function writeAppliesTo(string $code, ?string $appliesTo): int
    {
        $id = $this->idOf($code) ?? $this->insert($code);
        $this->types[$id]['appliesTo'] = $appliesTo;
        $this->types[$id]['dates'][1] = StoredTime::now();

        return $id;
    }

    public function delete(string $code): void
    {
        $id = $this->idOf($code);

        if (null !== $id) {
            unset($this->types[$id]);
        }
    }

    private function insert(string $code): int
    {
        $now = StoredTime::now();
        $this->types[++$this->last] = ['code' => $code, 'brief' => null, 'tone' => null, 'audience' => null, 'instructions' => null, 'fields' => null, 'appliesTo' => null, 'titles' => [], 'descriptions' => [], 'dates' => [$now, $now]];

        return $this->last;
    }

    private function idOf(string $code): ?int
    {
        foreach ($this->types as $id => $type) {
            if (GeneralCollation::fold($type['code']) === GeneralCollation::fold($code)) {
                return $id;
            }
        }

        return null;
    }

    /**
     * @return list<int>
     */
    private function ids(): array
    {
        $ids = array_keys($this->types);
        usort($ids, fn (int $a, int $b): int => GeneralCollation::compare($this->types[$a]['code'], $this->types[$b]['code']));

        return $ids;
    }

    private function stored(int $id): StoredPageType
    {
        $type = $this->types[$id];
        ksort($type['titles']);
        ksort($type['descriptions']);

        return new StoredPageType(
            $id,
            $type['code'],
            $type['brief'],
            $type['tone'],
            $type['audience'],
            $type['instructions'],
            $type['fields'],
            $type['titles'],
            $type['descriptions'],
            StoredTime::read($type['dates'][0]),
            StoredTime::read($type['dates'][1]),
            $type['appliesTo'],
        );
    }
}
