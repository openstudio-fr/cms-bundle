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
use Symfony\Component\HttpFoundation\Request;

// The front controller of the demonstration host, served by `php -S 0.0.0.0:8099 -t demo/public demo/public/index.php` with
// `DATABASE_URL` and `APP_ENV` in the environment (this file as the router script: without it the built-in server answers a missing
// file with an extension, a stylesheet or an image, by a 404 of its own). Its folder is also the web root the image filters need
// for `bin/console` to start. Played by `tests/Front/FrontControllerTest`.
require dirname(__DIR__).'/vendor/autoload.php';

$environment = getenv('APP_ENV') ?: 'prod';
$kernel = new Kernel($environment, 'prod' !== $environment && '0' !== getenv('APP_DEBUG'));
$request = Request::createFromGlobals();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
