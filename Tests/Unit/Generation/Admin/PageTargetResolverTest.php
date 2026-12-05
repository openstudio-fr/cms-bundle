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

namespace OpenStudio\CmsBundle\Tests\Unit\Generation\Admin;

use OpenStudio\CmsBundle\Generation\Admin\PageTargetResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The resolver of a host without a catalogue has no item of any type: a type is a 404 before anything is read.
 */
final class PageTargetResolverTest extends TestCase
{
    public function testAnItemOfAnyTypeIsNotFound(): void
    {
        // Built without its services: the answer comes before any of them is read.
        $resolver = (new \ReflectionClass(PageTargetResolver::class))->newInstanceWithoutConstructor();

        foreach (['content', 'folder', 'category', 'product', 'nothing'] as $type) {
            try {
                $resolver->resolve(Request::create('/'), 7, $type);
                self::fail($type.' was resolved.');
            } catch (NotFoundHttpException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
