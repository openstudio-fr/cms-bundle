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

namespace OpenStudio\CmsBundle\Tests\Unit\Generation;

use OpenStudio\CmsBundle\Generation\Admin\GenerationStream;
use OpenStudio\CmsBundle\Generation\Tool\MakeComponentTool;
use PHPUnit\Framework\TestCase;

/**
 * The stream of a generation names the tool that makes a component by its string, the core not naming the class of the
 * generator that owns it: the two stay equal, and the stream says what the model is doing.
 */
final class GenerationStreamTest extends TestCase
{
    public function testTheNameOfTheToolThatMakesAComponentIsTheOneTheGeneratorGivesIt(): void
    {
        self::assertSame(MakeComponentTool::NAME, GenerationStream::MAKE_COMPONENT_TOOL);
    }

    public function testATurnThatMakesAComponentSaysSo(): void
    {
        $events = $this->streamed(static fn (GenerationStream $stream) => $stream->onTurn(1, [MakeComponentTool::NAME]));

        self::assertStringContainsString('making a component of the site', $events);
        self::assertStringNotContainsString('looking through the site', $events);
    }

    public function testATurnThatReadsTheSiteSaysWhichTools(): void
    {
        $events = $this->streamed(static fn (GenerationStream $stream) => $stream->onTurn(1, ['read_url', 'search_pages']));

        self::assertStringContainsString('looking through the site (read_url, search_pages)', $events);
    }

    public function testATurnWithoutToolsSaysTheDocumentIsChecked(): void
    {
        self::assertStringContainsString('checking the document', $this->streamed(static fn (GenerationStream $stream) => $stream->onTurn(1, [])));
    }

    private function streamed(\Closure $act): string
    {
        $stream = new GenerationStream(static fn (string $message, array $parameters): string => strtr($message, $parameters));

        ob_start();

        try {
            $act($stream);
        } finally {
            $out = (string) ob_get_clean();
        }

        return $out;
    }
}
