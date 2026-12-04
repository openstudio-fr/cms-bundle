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
 * What an editor is told about the place where the AI of the host is set up: the settings screen of a shop, the
 * configuration of a Symfony application. Each host words it (`AiSettingsWording`); the core says when.
 */
enum AiSettingsSentence
{
    /** The budget of the AI is spent (a refusal of the gateway). */
    case BudgetSpent;
    /** The AI only allows providers of the European Union, and the one of the generator is not (a refusal of the gateway). */
    case OutsideTheJurisdiction;
    /** The usage is turned off, or no connection and model serves it (a refusal of the gateway). */
    case UsageOff;
    /** The key of the provider cannot be read (a refusal of the gateway). */
    case KeyUnreadable;
    /** The judge of a joined file gave no verdict (a refusal of the gateway). */
    case JoinedFileUnchecked;
    /** The answer was cut below the limit the generator asked: `%written%` and `%limit%` are given. */
    case CutBelowTheLimit;
    /** A file is joined to a brief of a page, and the judge of joined files is left out of the usage. */
    case JudgeLeftOutOfPages;
    /** A file is joined to the request of a component, and the judge of joined files is left out of the usage. */
    case JudgeLeftOutOfComponents;
    /** The generator of components cannot serve (the screens of the components). */
    case ComponentsUnavailable;
    /** Where to set the AI up, after the reasons it is not available (the settings screen). */
    case SetItUp;
    /** Where the reasoning effort is set (the settings screen). */
    case WhereTheEffortIsSet;
    /** The link to the AI settings, drawn where the host has an address for them (the settings screen). */
    case OpenTheSettings;
    /** What the card of the generator holds, and what it does not (the settings screen). */
    case WhatTheCardHolds;
    /** The help of the sentence shown under a generated page, which says where the mark machines read is set. */
    case GeneratedPageSentenceHelp;
}
