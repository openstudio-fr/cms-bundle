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

namespace OpenStudio\CmsBundle\Symfony\Address;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use OpenStudio\CmsBundle\Address\AddressForm;
use OpenStudio\CmsBundle\Address\AddressHolder;
use OpenStudio\CmsBundle\Address\AddressTakenException;
use OpenStudio\CmsBundle\Address\Holding;
use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Page\RemovedAddresses;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;

/**
 * The addresses of the pages in a table of the bundle, `cms_address`: one row
 * per address, the current one of a page and locale flagged, the others its
 * former addresses, answering 301 to it in one hop.
 *
 * The address is a VARBINARY with a unique index: matched byte for byte, never
 * through the case-insensitive collation of the database.
 *
 * The other objects of the application are its routes: a page given the path a
 * route answers on would take it over, since PageAddressListener runs before
 * the router. A route made of one variable and nothing else (`/{slug}`) answers
 * on every path and is not counted. The routes are read on a write or a check,
 * never on a request (rowsOnly()).
 */
final readonly class DbalPageAddresses implements PageAddresses
{
    public const string TABLE = 'cms_address';

    public function __construct(
        private Connection $connection,
        private ?RouterInterface $router = null,
    ) {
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

        $this->connection->transactional(static function (Connection $connection) use ($pageId, $locale, $address, $holder): void {
            $connection->executeStatement(
                'UPDATE '.self::TABLE.' SET is_current = 0 WHERE page_id = ? AND locale = ? AND is_current = 1',
                [$pageId, $locale],
            );

            if (Holding::Former === $holder->holding) {
                $connection->executeStatement(
                    'UPDATE '.self::TABLE.' SET page_id = ?, locale = ?, is_current = 1 WHERE address = ?',
                    [$pageId, $locale, $address],
                    [ParameterType::INTEGER, ParameterType::STRING, ParameterType::BINARY],
                );

                return;
            }

            $connection->insert(
                self::TABLE,
                ['address' => $address, 'page_id' => $pageId, 'locale' => $locale, 'is_current' => 1],
                ['address' => ParameterType::BINARY],
            );
        });
    }

    public function current(int $pageId, string $locale): ?string
    {
        return $this->currentOf([$pageId], $locale)[$pageId] ?? null;
    }

    public function currentOf(array $pageIds, string $locale): array
    {
        if ([] === $pageIds) {
            return [];
        }

        $rows = $this->connection->fetchAllAssociative(
            'SELECT page_id, address FROM '.self::TABLE.' WHERE page_id IN (?) AND locale = ? AND is_current = 1',
            [$pageIds, $locale],
            [ArrayParameterType::INTEGER, ParameterType::STRING],
        );

        $addresses = [];

        foreach ($rows as $row) {
            $addresses[(int) $row['page_id']] = (string) $row['address'];
        }

        return $addresses;
    }

    public function locales(int $pageId): array
    {
        return array_map(
            strval(...),
            $this->connection->fetchFirstColumn('SELECT locale FROM '.self::TABLE.' WHERE page_id = ? AND is_current = 1 ORDER BY locale', [$pageId]),
        );
    }

    public function holder(string $address): AddressHolder
    {
        $row = $this->connection->fetchAssociative(
            'SELECT page_id, locale, is_current FROM '.self::TABLE.' WHERE address = ?',
            [$address],
            [ParameterType::BINARY],
        );

        if (false !== $row) {
            return (bool) $row['is_current']
                ? AddressHolder::page((int) $row['page_id'], (string) $row['locale'])
                : AddressHolder::former((int) $row['page_id'], (string) $row['locale']);
        }

        $route = $this->routeOn($address);

        return null === $route ? AddressHolder::nobody() : AddressHolder::otherObject(\sprintf('the route "%s"', $route));
    }

    public function removeOfPages(array $pageIds): RemovedAddresses
    {
        if ([] === $pageIds) {
            return new RemovedAddresses(0, 0);
        }

        $deleted = $this->connection->executeStatement(
            'DELETE FROM '.self::TABLE.' WHERE page_id IN (?)',
            [$pageIds],
            [ArrayParameterType::INTEGER],
        );

        return new RemovedAddresses((int) $deleted, 0);
    }

    public function removeOfAllPages(): RemovedAddresses
    {
        return new RemovedAddresses((int) $this->connection->executeStatement('DELETE FROM '.self::TABLE), 0);
    }

    /** The table, added to the schema the application generates or migrates. */
    public static function withTable(Schema $schema): Schema
    {
        if ($schema->hasTable(self::TABLE)) {
            return $schema;
        }

        $table = Table::editor()
            ->setUnquotedName(self::TABLE)
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                // VARBINARY: compared byte for byte, whatever the collation of the database.
                Column::editor()->setUnquotedName('address')->setTypeName(Types::BINARY)->setLength(self::MAX_BYTES)->create(),
                Column::editor()->setUnquotedName('page_id')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('locale')->setTypeName(Types::STRING)->setLength(16)->create(),
                Column::editor()->setUnquotedName('is_current')->setTypeName(Types::BOOLEAN)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('cms_address_address')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('address')->create(),
                Index::editor()->setUnquotedName('cms_address_page')->setUnquotedColumnNames('page_id', 'locale', 'is_current')->create(),
            )
            ->create();

        return $schema->edit()->addTable($table)->create();
    }

    /**
     * The same table, without the routes of the application: what a request
     * asks before the router, which then matches the routes itself.
     */
    public function rowsOnly(): self
    {
        return new self($this->connection);
    }

    /**
     * The name of the route of the application that answers on this address,
     * if any, matched against every route but those made of one variable.
     */
    private function routeOn(string $address): ?string
    {
        if (!$this->router instanceof RouterInterface) {
            return null;
        }

        $routes = new RouteCollection();

        foreach ($this->router->getRouteCollection()->all() as $name => $route) {
            if (1 !== preg_match('#^/\{[^}/]+\}$#', $route->getPath())) {
                $routes->add($name, $route);
            }
        }

        try {
            return (string) ((new UrlMatcher($routes, $this->router->getContext()))->match('/'.$address)['_route'] ?? '/'.$address);
        } catch (MethodNotAllowedException) {
            // A route answers there, on another method.
            return '/'.$address;
        } catch (RoutingException) {
            return null;
        }
    }
}
