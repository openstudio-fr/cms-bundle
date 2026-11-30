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

namespace OpenStudio\CmsBundle\Probe;

use Propel\Runtime\Connection\ConnectionInterface;
use Thelia\Model\Lang;

final class NamesHost
{
    public function imported(Lang $lang): ?ConnectionInterface
    {
        return null;
    }

    public function inFull(): object
    {
        return new \TheliaCMS\Page\Admin\CmsActivityLog();
    }

    public function directory(): string
    {
        return THELIA_LOCAL_DIR.'media';
    }
}
