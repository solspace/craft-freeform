<?php

namespace Solspace\Freeform\Elements\Native;

use CraftCms\Cms\Cp\Data\NavItem;
use CraftCms\Cms\Element\Eloquent\EloquentElement;
use Solspace\Freeform\Elements\Submission;

/**
 * a minimal native Submission element on `CraftCms\Cms\Element\Eloquent\EloquentElement`.
 *
 * It is deliberately NOT registered as an element type, has no CP index/nav, and is NOT used by any production
 * code path. {@see Submission} stays the real element. The only proves that
 * the Craft 6 native element API can be constructed, introspected and queried over the Freeform schema, and
 * documents why it cannot replace `Submission` yet.
 *
 * Craft 6 ONLY (extends a class that does not exist in the Craft 5 vendor tree).
 *
 * @extends EloquentElement<SubmissionSpikeModel>
 */
class SubmissionSpikeElement extends EloquentElement
{
    public const REF_HANDLE = 'freeformSubmissionSpike';

    #[\Override]
    public static function modelClass(): string
    {
        return SubmissionSpikeModel::class;
    }

    #[\Override]
    public static function displayName(): string
    {
        return 'Submission (native spike)';
    }

    #[\Override]
    public static function pluralDisplayName(): string
    {
        return 'Submissions (native spike)';
    }

    #[\Override]
    public static function refHandle(): ?string
    {
        return self::REF_HANDLE;
    }

    /** No CP index: the real Submission element owns `freeform/submissions`. */
    #[\Override]
    public static function cpIndexUri(): ?string
    {
        return null;
    }

    #[\Override]
    public static function cpNavItem(): ?NavItem
    {
        return null;
    }

    /**
     * What the real `Submission` keeps per-form in `freeform_submissions_<handle>` and the cannot express:
     * columns are discovered from ONE table ({@see modelColumns()}).
     */
    public static function unmodelledStorage(): string
    {
        return 'freeform_submissions_<form handle> (dynamic columns, one table per form)';
    }
}
