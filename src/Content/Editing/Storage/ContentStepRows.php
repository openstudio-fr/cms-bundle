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

namespace OpenStudio\CmsBundle\Content\Editing\Storage;

use OpenStudio\CmsBundle\Content\Editing\ContentKey;

/**
 * The steps of Undo and Redo, in `cms_content_step`: one stack per content (kind, id) and language, shared by
 * whoever edits it. The kind is stored as given (a page, or a kind of item of the catalogue): no key points to
 * the content, so the code that deletes one removes its steps with `removeOfContent()`.
 *
 * Whether a step may be played on the stored draft is decided by the caller, from the documents a step holds.
 * Every gesture names the key, so a step of one stack is never reached through another. Dates come from the
 * clock of the core.
 */
interface ContentStepRows
{
    /** Stores a step as not undone, and gives its id. */
    public function add(ContentKey $key, StepValues $values): int;

    /** The step Undo would play: the not undone one with the highest id; null when there is none. */
    public function latestDone(ContentKey $key): ?StoredStep;

    /** The step Redo would play: the undone one with the lowest id; null when there is none. */
    public function firstUndone(ContentKey $key): ?StoredStep;

    /** Marks the step of this key undone and rewrites the document it holds from before; another key's step is left alone. */
    public function markUndone(ContentKey $key, int $id, string $documentBefore): void;

    /** Marks the step of this key not undone and rewrites the document it holds from after; another key's step is left alone. */
    public function markRedone(ContentKey $key, int $id, string $documentAfter): void;

    /** Removes the undone steps of the key, the ones Redo could still play; gives how many went. */
    public function removeUndone(ContentKey $key): int;

    /**
     * Keeps the `$kept` steps of the key with the highest ids and removes the others, whether undone or not;
     * gives how many went. With fewer than `$kept` steps nothing goes.
     */
    public function keepLatest(ContentKey $key, int $kept): int;

    /** Removes the steps of a content in every language; gives how many went. */
    public function removeOfContent(string $kind, int $contentId): int;
}
