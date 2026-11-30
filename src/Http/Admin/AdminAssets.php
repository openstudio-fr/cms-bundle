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

namespace OpenStudio\CmsBundle\Http\Admin;

/**
 * The scripts and stylesheets of the screens, as the host serves them. A path is the one the templates write
 * (`assets/linked-pages.js`), relative to the folder of the back-office templates of the module.
 */
interface AdminAssets
{
    /** The address the browser loads the file from. */
    public function url(string $path): string;

    /** What changes when the file does, to put after the address (`?v=`): twelve hexadecimal characters. */
    public function version(string $path): string;
}
