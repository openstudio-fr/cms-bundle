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

namespace OpenStudio\CmsBundle\Tests\Contract\Settings;

use OpenStudio\CmsBundle\Settings\SiteIcon;

/**
 * The icon of the site, written once: what a host stores as its icon is served only when it names an image
 * file that exists in the one folder of the icons. The host stores the name, the case puts the files in the
 * folder the host gave.
 */
trait SiteIconContract
{
    /**
     * An empty folder where the host looks for its icons.
     */
    abstract protected function iconDirectory(): string;

    /**
     * The icon as the host reads it when `$name` is stored as its icon (null: nothing stored). A host that
     * stores the path of a file keeps the last segment of the name, in the folder above.
     */
    abstract protected function iconWith(?string $name): SiteIcon;

    public function testNoNameIsNoIcon(): void
    {
        file_put_contents($this->iconDirectory().'/icon.png', 'x');

        foreach ([null, '', '   '] as $name) {
            $icon = $this->iconWith($name);

            self::assertNull($icon->path(), var_export($name, true));
            self::assertFalse($icon->exists());
        }
    }

    public function testANameOfAFileTheFolderHoldsIsTheIcon(): void
    {
        file_put_contents($this->iconDirectory().'/icon.png', 'x');
        file_put_contents($this->iconDirectory().'/other.svg', 'y');

        $icon = $this->iconWith('icon.png');

        self::assertSame($this->iconDirectory().'/icon.png', $icon->path());
        self::assertTrue($icon->exists());
        self::assertSame($this->iconDirectory().'/other.svg', $this->iconWith('other.svg')->path(), 'The one that is named, not the first.');
    }

    public function testAPathInTheNameIsCutToItsLastSegment(): void
    {
        file_put_contents($this->iconDirectory().'/icon.png', 'x');

        self::assertSame($this->iconDirectory().'/icon.png', $this->iconWith('../../elsewhere/icon.png')->path());
    }

    public function testATypeThatIsNoImageIsNeverServed(): void
    {
        file_put_contents($this->iconDirectory().'/config.php', '<?php');
        file_put_contents($this->iconDirectory().'/icon.png.php', '<?php');

        self::assertNull($this->iconWith('config.php')->path());
        self::assertNull($this->iconWith('icon.png.php')->path());
    }

    public function testANameWhoseFileIsMissingIsNoIcon(): void
    {
        file_put_contents($this->iconDirectory().'/icon.png', 'x');

        $icon = $this->iconWith('gone.png');

        self::assertNull($icon->path());
        self::assertFalse($icon->exists());
    }
}
