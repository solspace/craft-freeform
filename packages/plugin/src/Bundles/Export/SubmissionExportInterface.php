<?php

namespace Solspace\Freeform\Bundles\Export;

use CraftCms\Cms\Element\Queries\Contracts\ElementQueryInterface;
use Solspace\Freeform\Bundles\Export\Collections\FieldDescriptorCollection;
use Solspace\Freeform\Bundles\Export\Events\PrepareExportValueEvent;
use Solspace\Freeform\Bundles\Export\Objects\Column;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\DataObjects\ExportSettings;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

interface SubmissionExportInterface
{
    /**
     * @deprecated 6.0.0 Listen for {@see PrepareExportValueEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_PREPARE_EXPORT_VALUE = 'prepare-export-value';

    public function __construct(
        Form $form,
        ElementQueryInterface $query,
        FieldDescriptorCollection $fieldDescriptors,
        ExportSettings $settings
    );

    public static function getLabel(): string;

    public function getMimeType(): string;

    public function getFileExtension(): string;

    public function getSettings(): ExportSettings;

    public function export($resource): void;

    public function getQuery(): ElementQueryInterface;

    /**
     * @return Column[][][]|\Generator
     */
    public function getRowBatch(int $size = 100): \Generator;
}
