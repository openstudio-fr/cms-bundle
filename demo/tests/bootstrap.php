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

use App\Kernel;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;

require dirname(__DIR__).'/vendor/autoload.php';

// A new database for each run, with the schema Doctrine generates: the tables of
// the bundle come through its schema listeners, as in an application.
// In debug, so that a container cached before a change of the bundle is built
// again: without it, a new schema listener is missed and its table never created.
$kernel = new Kernel('test', true);
$kernel->boot();

/** @var ManagerRegistry $doctrine */
$doctrine = $kernel->getContainer()->get('doctrine');
/** @var EntityManagerInterface $entityManager */
$entityManager = $doctrine->getManager();
$parameters = $entityManager->getConnection()->getParams();
$database = $parameters['dbname'] ?? throw new LogicException('DATABASE_URL names a database.');

$server = DriverManager::getConnection(array_diff_key($parameters, ['dbname' => true, 'url' => true]));
$server->executeStatement(sprintf('DROP DATABASE IF EXISTS `%s`', $database));
$server->executeStatement(sprintf('CREATE DATABASE `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci', $database));
$server->close();

(new SchemaTool($entityManager))->createSchema([]);

$kernel->shutdown();
