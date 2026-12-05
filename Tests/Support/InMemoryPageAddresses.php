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

use OpenStudio\CmsBundle\Address\AddressForm;
use OpenStudio\CmsBundle\Address\AddressHolder;
use OpenStudio\CmsBundle\Address\AddressTakenException;
use OpenStudio\CmsBundle\Address\Holding;
use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Page\RemovedAddresses;

/**
 * The addresses of the pages held in memory, for the unit tests of the code
 * that reads or writes them: one row per address, the current one of a page
 * and language flagged, the others answering 301 to it.
 */
final class InMemoryPageAddresses implements PageAddresses
{
    /** @var array<string, array{page: int, locale: string, current: bool}> by address */
    private array $rows = [];

    /** @var array<string, string> by address: what another object of the host is */
    private array $otherObjects = [];

    public function heldByAnotherObject(string $address, string $description = 'product #1'): void
    {
        $this->otherObjects[$address] = $description;
    }

    public function write(int $pageId, string $locale, string $address): void
    {
        AddressForm::check($address);

        $holder = $this->holder($address);

        if (Holding::Page === $holder->holding && $holder->isOf($pageId, $locale)) {
            return;
        }

        if (!$holder->lets($pageId, $locale)) {
            throw new AddressTakenException($address, $holder);
        }

        foreach ($this->rows as $key => $row) {
            if ($row['page'] === $pageId && $row['locale'] === $locale) {
                $this->rows[$key]['current'] = false;
            }
        }

        $this->rows[$address] = ['page' => $pageId, 'locale' => $locale, 'current' => true];
    }

    public function current(int $pageId, string $locale): ?string
    {
        foreach ($this->rows as $address => $row) {
            if ($row['current'] && $row['page'] === $pageId && $row['locale'] === $locale) {
                return (string) $address;
            }
        }

        return null;
    }

    public function currentOf(array $pageIds, string $locale): array
    {
        $current = [];

        foreach ($pageIds as $pageId) {
            if (null !== $address = $this->current($pageId, $locale)) {
                $current[$pageId] = $address;
            }
        }

        return $current;
    }

    public function locales(int $pageId): array
    {
        $locales = [];

        foreach ($this->rows as $row) {
            if ($row['current'] && $row['page'] === $pageId) {
                $locales[] = $row['locale'];
            }
        }

        return array_values(array_unique($locales));
    }

    public function holder(string $address): AddressHolder
    {
        if (isset($this->otherObjects[$address])) {
            return AddressHolder::otherObject($this->otherObjects[$address]);
        }

        if (!isset($this->rows[$address])) {
            return AddressHolder::nobody();
        }

        $row = $this->rows[$address];

        return $row['current'] ? AddressHolder::page($row['page'], $row['locale']) : AddressHolder::former($row['page'], $row['locale']);
    }

    public function removeOfPages(array $pageIds): RemovedAddresses
    {
        $total = 0;

        foreach ($this->rows as $address => $row) {
            if (\in_array($row['page'], $pageIds, true)) {
                unset($this->rows[$address]);
                ++$total;
            }
        }

        return new RemovedAddresses($total, 0);
    }

    public function removeOfAllPages(): RemovedAddresses
    {
        $total = \count($this->rows);
        $this->rows = [];

        return new RemovedAddresses($total, 0);
    }
}
