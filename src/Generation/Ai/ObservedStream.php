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

namespace OpenStudio\CmsBundle\Generation\Ai;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRefusal;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayResponse;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\RefusalKind;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\StreamEnd;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\StreamText;
use OpenStudio\CmsBundle\Generation\GenerationObserverInterface;

/**
 * Reads a stream of the gateway to its end: tells the observer how many
 * characters of text have arrived, and hands back the whole response the last
 * event carries.
 *
 * Tells a stream cut half way from a failure before any event: the core has
 * retried the latter by itself, and it stays a failure; the former is a
 * StreamCutException, which the generator may take up once.
 */
final readonly class ObservedStream
{
    /**
     * @param iterable<object> $events StreamText and StreamEnd are read, any other event is let go
     *
     * @throws StreamCutException when the stream was cut after its first event, or ended without its last event
     * @throws GatewayRefusal     when the provider failed before any event, or for good
     */
    public function read(iterable $events, ?GenerationObserverInterface $observer = null): GatewayResponse
    {
        $characters = 0;
        $received = false;

        try {
            foreach ($events as $event) {
                $received = true;

                if ($event instanceof StreamText) {
                    $characters += mb_strlen($event->text);
                    $observer?->onText($characters);
                } elseif ($event instanceof StreamEnd) {
                    return $event->response;
                }
                // A StreamProgress, or any other event, counts as received and the observer is not told of it.
            }
        } catch (GatewayRefusal $refusal) {
            if (RefusalKind::ProviderDown === $refusal->kind && $refusal->retryable) {
                if ($refusal->withoutItsEnd) {
                    throw StreamCutException::endedEarly();
                }

                if ($received) {
                    throw StreamCutException::after($refusal);
                }
            }

            throw $refusal;
        }

        throw StreamCutException::endedEarly();
    }
}
