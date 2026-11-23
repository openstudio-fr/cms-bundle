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

namespace OpenStudio\CmsBundle\Content\Site\Storage;

/**
 * The storage of the components of the site (`cms_component`): one row each, a unique code, no
 * translation. Every adapter gives the same rows and the same order (by code).
 */
interface ComponentRows
{
    /**
     * @return list<StoredComponent> by code
     */
    public function all(): array;

    /**
     * @return list<StoredComponent> by code
     */
    public function withStatus(string $status): array;

    public function find(string $code): ?StoredComponent;

    public function findById(int $id): ?StoredComponent;

    /**
     * Adds a component, both dates stamped, and returns its id.
     *
     * @throws ComponentCodeTakenException when a component holds the code, even one added a moment before
     */
    public function add(ComponentValues $values, ?int $author): int;

    /**
     * Rewrites every value but the code, with the author of the change, `updated_at` stamped,
     * `created_at` and the creator kept. An unknown code changes nothing.
     */
    public function rewrite(string $code, ComponentValues $values, ?int $author): void;

    /** Only the status and the author of the change, `updated_at` stamped. An unknown code changes nothing. */
    public function setStatus(string $code, string $status, ?int $author): void;

    /** An unknown code is no error. */
    public function remove(string $code): void;
}
