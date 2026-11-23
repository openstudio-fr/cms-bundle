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

namespace TheliaCMS\Content\Site;

use OpenStudio\CmsBundle\Content\Site\InvalidSiteComponentException;
use OpenStudio\CmsBundle\Content\Site\KeptSiteComponents;
use OpenStudio\CmsBundle\Content\Site\SiteComponent;
use OpenStudio\CmsBundle\Content\Site\Storage\ComponentCodeTakenException;
use OpenStudio\CmsBundle\Content\Site\Storage\ComponentRows;
use OpenStudio\CmsBundle\Content\Site\Storage\ComponentValues;
use OpenStudio\CmsBundle\Content\Site\Storage\StoredComponent;
use OpenStudio\CmsBundle\Security\AdministratorAccess;

/**
 * The components of the site, as `cms_component` holds them.
 *
 * A component is saved as the validator gave it back; the repository checks
 * nothing but that its code is free. Only the `ready` ones are components of
 * the catalogue; a `draft` is the one an editor is still looking at.
 */
final readonly class SiteComponentRepository implements KeptSiteComponents
{
    public const string STATUS_DRAFT = 'draft';

    public const string STATUS_READY = 'ready';

    public function __construct(
        private ComponentRows $rows,
        private ?AdministratorAccess $access = null,
    ) {
    }

    /**
     * @return list<SiteComponent> the components kept for the whole site, by code
     */
    public function ready(): array
    {
        return array_map(self::fromStored(...), $this->rows->withStatus(self::STATUS_READY));
    }

    /**
     * Every component of the site, the prototypes included: what a stored
     * document may name, what renders and what is styled.
     *
     * @return list<SiteComponent> by code
     */
    public function all(): array
    {
        return array_map(self::fromStored(...), $this->rows->all());
    }

    /**
     * The codes of the prototypes: components made from a page or by the
     * generator writing one, kept in `draft` until someone keeps them for
     * the whole site. A prototype renders on the pages that hold it and is
     * edited by hand there; it is offered to nobody else.
     *
     * @return list<string>
     */
    public function prototypes(): array
    {
        return array_map(static fn (StoredComponent $row): string => $row->code, $this->rows->withStatus(self::STATUS_DRAFT));
    }

    /**
     * A prototype kept for the whole site: from then on it is offered to the
     * generator and on the content screen of every page.
     */
    public function promote(string $code): void
    {
        if (null === $this->rows->find($code)) {
            throw new \InvalidArgumentException(\sprintf('The site has no component "%s".', $code));
        }

        $this->rows->setStatus($code, self::STATUS_READY, $this->access?->administratorId());
    }

    public function kept(string $code): ?SiteComponent
    {
        $row = $this->rows->find($code);

        return null === $row || self::STATUS_READY !== $row->status ? null : self::fromStored($row);
    }

    public function find(string $code): ?SiteComponent
    {
        $row = $this->rows->find($code);

        return null === $row ? null : self::fromStored($row);
    }

    /**
     * The code of the component a row of the ledger points at, or null when
     * the row is gone.
     */
    public function codeOf(int $id): ?string
    {
        return $this->rows->findById($id)?->code;
    }

    /**
     * The id of the row of a component, 0 for a code the site does not hold.
     */
    public function idOf(string $code): int
    {
        return $this->rows->find($code)->id ?? 0;
    }

    public function status(string $code): ?string
    {
        return $this->rows->find($code)?->status;
    }

    /**
     * Creates the component, or replaces what its code holds.
     *
     * @param string|null $replacing    the code of the component this one replaces; null for a new one, whose code must be free
     * @param int|null    $generationId the call the version comes from, when one of its versions is kept; null for a version no call gave (made by hand, imported, copied), and the mark goes
     *
     * @throws InvalidSiteComponentException when a new component takes a code already used
     */
    public function save(SiteComponent $component, string $status, ?string $replacing = null, ?int $generationId = null): void
    {
        if (!\in_array($status, [self::STATUS_DRAFT, self::STATUS_READY], true)) {
            throw new \InvalidArgumentException(\sprintf('A component is "draft" or "ready", not "%s".', $status));
        }

        $existing = $this->rows->find($replacing ?? $component->code);

        if (null === $replacing && null !== $existing) {
            throw InvalidSiteComponentException::because([\sprintf('The code "%s" is already the one of a component of the site.', $component->code)]);
        }

        if (null !== $replacing && $replacing !== $component->code) {
            throw InvalidSiteComponentException::because([\sprintf('The code of a component never changes: "%s" stays "%s".', $replacing, $component->code)]);
        }

        $adminId = $this->access?->administratorId();
        $values = new ComponentValues(
            $component->code,
            $component->label,
            $component->description,
            json_encode($component->props, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES),
            json_encode((object) $component->sample, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES),
            $component->template,
            $component->css,
            // A component without a mark leaves the mark it has: nothing a
            // person does to it here takes the mark of a generated one away.
            $component->provenance ?? $existing?->provenance,
            $status,
            // What saves the same version again (its example) passes the call
            // the row has; anything else is a version of its own.
            $generationId,
        );

        if (null === $existing) {
            try {
                $this->rows->add($values, $adminId);
            } catch (ComponentCodeTakenException) {
                throw InvalidSiteComponentException::because([\sprintf('The code "%s" is already the one of a component of the site.', $component->code)]);
            }

            return;
        }

        $this->rows->rewrite($component->code, $values, $adminId);
    }

    /**
     * The call whose version the component holds, when it was kept from one
     * since the module wrote it down: the mark of the history.
     */
    public function generationOf(string $code): ?int
    {
        return $this->rows->find($code)?->generationId;
    }

    public function delete(string $code): void
    {
        $this->rows->remove($code);
    }

    private static function fromStored(StoredComponent $row): SiteComponent
    {
        return new SiteComponent(
            $row->code,
            $row->label,
            $row->description,
            self::list($row->props),
            self::object($row->sample),
            (string) $row->template,
            (string) $row->css,
            $row->provenance,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function list(?string $json): array
    {
        $value = json_decode((string) $json, true);

        return \is_array($value) && array_is_list($value) ? array_values(array_filter($value, 'is_array')) : [];
    }

    /**
     * @return array<string, mixed>
     */
    private static function object(?string $json): array
    {
        $value = json_decode((string) $json, true);

        return \is_array($value) ? $value : [];
    }
}
