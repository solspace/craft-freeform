<?php

namespace Solspace\Freeform\Bundles\Fields\Implementations\TableField;

use CraftCms\Cms\Asset\Elements\Asset;
use CraftCms\Cms\Support\Facades\Assets;
use CraftCms\Cms\Support\Html;
use Solspace\Freeform\Events\Submissions\RenderTableValueEvent;
use Solspace\Freeform\Fields\Implementations\Pro\TableField;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

use function CraftCms\Cms\template;

class TableFieldBundle extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RenderTableValueEvent::class, [$this, 'renderTableValue'])
        ;
    }

    public static function getPriority(): int
    {
        return 10;
    }

    public function renderTableValue(RenderTableValueEvent $event): void
    {
        $field = $event->getField();
        if (!$field instanceof TableField) {
            return;
        }

        $layout = $field->getTableLayout();
        $rows = $field->getValue();
        $value = '<table>';
        foreach ($rows as $row) {
            $value .= '<tr>';
            foreach ($layout as $index => $column) {
                $type = $column->type ?? TableField::COLUMN_TYPE_STRING;
                $cellValue = $row[$index] ?? null;

                if (TableField::COLUMN_TYPE_FILE === $type) {
                    $value .= '<td>'.$this->renderFileCellValue($cellValue).'</td>';
                } else {
                    $value .= '<td>'.Html::encode((string) $cellValue).'</td>';
                }
            }
            $value .= '</tr>';
        }
        $value .= '</table>';

        $event->setOutput(Html::decode($value));
    }

    private function renderFileCellValue(mixed $value): string
    {
        $assetIds = [];
        if (\is_array($value)) {
            foreach ($value as $item) {
                if (\is_scalar($item) && is_numeric((string) $item)) {
                    $assetId = (int) $item;
                    if ($assetId > 0) {
                        $assetIds[] = $assetId;
                    }
                }
            }
        } elseif (\is_scalar($value) && is_numeric((string) $value)) {
            $assetId = (int) $value;
            if ($assetId > 0) {
                $assetIds[] = $assetId;
            }
        }

        $assetIds = array_values(array_unique($assetIds));
        if (empty($assetIds)) {
            return '';
        }

        $output = '<div class="inline-chips">';
        foreach ($assetIds as $assetId) {
            /** @var null|Asset $asset */
            $asset = Assets::getAssetById($assetId);
            if ($asset) {
                $output .= template('freeform/_components/fields/file.html', ['asset' => $asset]);

                continue;
            }

            $output .= Html::tag(
                'span',
                Freeform::t('Missing asset #{id}', ['id' => $assetId]),
                ['class' => 'chip']
            );
        }
        $output .= '</div>';

        return $output;
    }
}
