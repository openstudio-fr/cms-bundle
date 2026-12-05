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

namespace OpenStudio\CmsBundle\Tests\Unit\Symfony\Form;

use OpenStudio\CmsBundle\Form\FormSubmitted;
use OpenStudio\CmsBundle\Symfony\Form\EventSubmissionAnnouncer;
use OpenStudio\CmsBundle\Tests\Support\LineLogger;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

final class EventSubmissionAnnouncerTest extends TestCase
{
    public function testAKeptSubmissionIsDispatchedAsAnEventWithItsFormItsIdAndItsLanguage(): void
    {
        $events = new EventDispatcher();
        $heard = [];
        $events->addListener(FormSubmitted::class, static function (FormSubmitted $submitted) use (&$heard): void {
            $heard[] = [$submitted->formCode, $submitted->submissionId, $submitted->locale];
        });

        (new EventSubmissionAnnouncer($events, new LineLogger()))->announce(new FormSubmitted('contact', 42, 'fr_FR'));

        self::assertSame([['contact', 42, 'fr_FR']], $heard);
    }

    public function testAListenerThatFailsLosesNoMessageAndIsSaidInTheLog(): void
    {
        $events = new EventDispatcher();
        $events->addListener(FormSubmitted::class, static function (): void {
            throw new \RuntimeException('The CRM is down.');
        });
        $logger = new LineLogger();

        (new EventSubmissionAnnouncer($events, $logger))->announce(new FormSubmitted('contact', 42, 'fr_FR'));

        self::assertCount(1, $logger->lines);
        self::assertStringContainsString('The CRM is down.', $logger->lines[0]);
    }
}
