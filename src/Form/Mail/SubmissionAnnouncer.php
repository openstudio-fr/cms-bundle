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

namespace OpenStudio\CmsBundle\Form\Mail;

use OpenStudio\CmsBundle\Form\FormSubmitted;

/**
 * The port that tells the host a submission was kept (and only a kept one: a message the form does not keep has no id).
 * Thelia: the webhook of the module. Symfony: the event `FormSubmitted`, for the application to listen to.
 */
interface SubmissionAnnouncer
{
    public function announce(FormSubmitted $submitted): void;
}
