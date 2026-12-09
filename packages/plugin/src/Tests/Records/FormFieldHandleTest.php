<?php

namespace Solspace\Freeform\Tests\Records;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Records\Form\FormFieldRecord;

#[CoversClass(FormFieldRecord::class)]
class FormFieldHandleTest extends TestCase
{
    public function testValidatesFinalLayoutInsteadOfDeletedOrRenamedDatabaseHandles(): void
    {
        $record = $this->record('hero');
        $record->setLayoutHandles(['current' => 'hero', 'other' => 'hero_1']);
        $record->validateFormHandleUniqueness('formId');
        self::assertTrue($record->errors()->isEmpty());
    }

    public function testStillRejectsRealDuplicatesIncludingCaseVariants(): void
    {
        $record = $this->record('hero');
        $record->setLayoutHandles(['current' => 'hero', 'other' => 'Hero']);
        $record->validateFormHandleUniqueness('formId');
        self::assertTrue($record->errors()->has('handle'));
        self::assertSame(['Handle used more than once.'], $record->errors()->get('handle'));
        $record->clearErrors('handle');
        self::assertTrue($record->errors()->isEmpty());
    }

    private function record(string $handle): FormFieldRecord
    {
        $record = $this->getMockBuilder(FormFieldRecord::class)->disableOriginalConstructor()->onlyMethods(['__get'])->getMock();
        $record->method('__get')->willReturnMap([['uid', 'current'], ['metadata', (object) ['handle' => $handle]]]);

        return $record;
    }
}
