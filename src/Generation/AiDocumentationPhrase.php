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

namespace OpenStudio\CmsBundle\Generation;

/**
 * The words of the help pages of the back office that name the AI of the host: where it is set up, and what stands between
 * the module and the provider (the AI layer of a shop, the platform of a Symfony application). Each host words them
 * (`AiSettingsWording::documentation()`); the page keeps the rest of its text.
 */
enum AiDocumentationPhrase
{
    /** Where the AI is set up, after "in" or "by": a noun phrase. */
    case Place;
    /** What stands between the module and the provider, in the middle of a sentence. */
    case Layer;
    /** The same, as the heading of a step (first letter in capital). */
    case LayerHeading;
    /** The same, as the name of a lane of the diagram of a brief. */
    case LayerLane;
    /** What that layer does of a request, after its heading; one or two sentences. */
    case LayerDuty;
    /** The step of the diagram where it works: three short lines, separated by `|`. */
    case LayerDiagramStep;
    /** The step of the diagram that saves the draft: three short lines, separated by `|`. */
    case SavingDiagramStep;
    /** When the draft keeps the mark of an AI provenance: what follows "keeps the AI provenance mark". */
    case MarkKept;
    /** What the history notes of a call: what follows "the history notes". */
    case HistoryNote;
}
