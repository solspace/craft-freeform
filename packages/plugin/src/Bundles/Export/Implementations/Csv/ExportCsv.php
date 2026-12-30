<?php

namespace Solspace\Freeform\Bundles\Export\Implementations\Csv;

use Solspace\Freeform\Bundles\Export\AbstractSubmissionExport;
use Solspace\Freeform\Bundles\Export\Interfaces\StringValueExportInterface;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Fields\Implementations\Pro\LocationField;
use Solspace\Freeform\Fields\Implementations\Pro\TableField;
use Solspace\Freeform\Library\Helpers\StringHelper;

class ExportCsv extends AbstractSubmissionExport implements StringValueExportInterface
{
    public const TYPE = 'csv';

    public static function getLabel(): string
    {
        return 'CSV';
    }

    public function getMimeType(): string
    {
        return 'text/csv';
    }

    public function getFileExtension(): string
    {
        return 'csv';
    }

    public function export($resource): void
    {
        $columnLabels = $this->prepareColumnLabels();
        if (empty($columnLabels)) {
            return;
        }

        $this->writeToFile($resource, $columnLabels);

        foreach ($this->getRowBatch() as $rows) {
            foreach ($rows as $columns) {
                $values = [];
                $extraRows = 0;
                foreach ($columns as $column) {
                    $field = $column->getField();
                    $value = $column->getValue();

                    if ($field instanceof LocationField) {
                        foreach (['search', ...array_keys(LocationField::COMPONENTS)] as $key) {
                            $values[] = \is_array($value) ? ($value[$key] ?? '') : '';
                        }
                    } elseif ($field instanceof TableField) {
                        $extraRows = max($extraRows, \count($value) - 1);
                        foreach ($this->extractTableRow(0, $value, $field) as $tableColumns) {
                            $values[] = $tableColumns;
                        }
                    } else {
                        $values[] = $value;
                    }
                }

                $this->writeToFile($resource, $values);

                if ($extraRows) {
                    for ($i = 1; $i <= $extraRows; ++$i) {
                        $values = [];
                        foreach ($columns as $column) {
                            $field = $column->getField();
                            $value = $column->getValue();

                            if ($field instanceof FieldInterface) {
                                if ($field instanceof TableField) {
                                    foreach ($this->extractTableRow($i, $value, $field) as $tableColumns) {
                                        $values[] = $tableColumns;
                                    }
                                } elseif ($field instanceof LocationField) {
                                    array_push($values, ...array_fill(0, 1 + \count(LocationField::COMPONENTS), ''));
                                } else {
                                    $values[] = '';
                                }
                            } else {
                                $values[] = '';
                            }
                        }

                        $this->writeToFile($resource, $values);
                    }
                }
            }
        }
    }

    protected function writeToFile($resource, array $values): void
    {
        $cells = array_map($this->encodeCell(...), $values);
        fwrite($resource, implode(',', $cells)."\n");
    }

    private function encodeCell(mixed $value): string
    {
        $cell = (string) $value;
        if (\is_string($value)) {
            $startsWithFormula = preg_match('/\A[\p{Z}\p{C}]*[=+@＝＋－＠-]/u', $cell);
            if (false === $startsWithFormula) {
                $startsWithFormula = preg_match('/\A[\x00-\x20]*[=+@-]/', $cell);
            }

            if ($startsWithFormula) {
                // Excel treats a tab inside a quoted field as text.
                $cell = "\t".$cell;
            } elseif ('' !== $cell && str_contains("\0\t\r\n", $cell[0])) {
                $cell = "'".$cell;
            }
        }

        if (false !== strpbrk($cell, "\",;\t\r\n ")) {
            return '"'.str_replace('"', '""', $cell).'"';
        }

        return $cell;
    }

    private function extractTableRow(int $rowIndex, array $tableValues, TableField $field): array
    {
        $values = [];

        $layout = $field->getTableLayout();
        foreach ($layout as $index => $column) {
            $tableColumnValue = $tableValues[$rowIndex][$index] ?? null;
            if (\is_array($tableColumnValue) || \is_object($tableColumnValue)) {
                $tableColumnValue = StringHelper::implodeRecursively(', ', (array) $tableColumnValue);
            }

            $values[] = $tableColumnValue;
        }

        return $values;
    }

    private function prepareColumnLabels(): array
    {
        $form = $this->getForm();
        $descriptors = $this->getFieldDescriptors();
        $isHandlesAsNames = $this->getSettings()->isHandlesAsNames();

        $labels = [];
        foreach ($descriptors as $descriptor) {
            if (!$descriptor->isUsed()) {
                continue;
            }

            $field = $form->get($descriptor->getId());
            if (!$field) {
                $labels[] = $isHandlesAsNames ? $descriptor->getId() : $descriptor->getLabel();

                continue;
            }

            if ($field instanceof LocationField) {
                foreach (['search' => 'Address Search', ...$field->getComponentLabels()] as $key => $label) {
                    $labels[] = $isHandlesAsNames ? $field->getHandle().'.'.$key : $field->getLabel().': '.$label;
                }
            } elseif ($field instanceof TableField) {
                foreach ($field->getTableLayout() as $layout) {
                    $labels[] = $layout->label ?? '-';
                }
            } else {
                $labels[] = $isHandlesAsNames ? $field->getHandle() : $field->getLabel();
            }
        }

        return $labels;
    }
}
