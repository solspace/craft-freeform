<?php

namespace Solspace\Freeform\Tests\Library\Export;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PHPUnit\Framework\Attributes\CoversClass;
use Solspace\Freeform\Bundles\Export\Collections\FieldDescriptorCollection;
use Solspace\Freeform\Bundles\Export\Implementations\Excel\ExportExcel;
use Solspace\Freeform\Bundles\Export\Objects\FieldDescriptor;

#[CoversClass(ExportExcel::class)]
class ExportExcelTest extends BaseExportTestingCase
{
    public function testFormulaTextIsStoredAsTextAndOrdinaryNumbersStayNumeric(): void
    {
        $descriptors = (new FieldDescriptorCollection())
            ->add(new FieldDescriptor('id', 'ID'))
            ->add(new FieldDescriptor('title', 'Title'))
        ;
        $this->generateSubmissions([
            ['id' => 12, 'title' => '=1+2'],
            ['id' => 13, 'title' => 'Account update'],
        ]);
        $file = tmpfile();
        self::assertIsResource($file);

        try {
            (new ExportExcel($this->formMock, $this->queryMock, $descriptors))->export($file);
            $workbook = (new Xlsx())->load(stream_get_meta_data($file)['uri']);
            $sheet = $workbook->getActiveSheet();

            self::assertSame(DataType::TYPE_STRING, $sheet->getCell('B2')->getDataType());
            self::assertSame('=1+2', $sheet->getCell('B2')->getValue());
            self::assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('A2')->getDataType());
            self::assertSame(12, $sheet->getCell('A2')->getValue());
            self::assertSame('Account update', $sheet->getCell('B3')->getValue());
        } finally {
            fclose($file);
        }
    }
}
