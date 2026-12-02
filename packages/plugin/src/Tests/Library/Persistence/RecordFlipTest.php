<?php

namespace Solspace\Freeform\Tests\Library\Persistence;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Library\Persistence\Record;
use Solspace\Freeform\Library\Persistence\SoftRecord;
use Solspace\Freeform\Library\Persistence\SoftRecordQuery;
use Solspace\Freeform\Library\Persistence\SoftRelationQuery;
use Solspace\Freeform\migrations\Install;
use Solspace\Freeform\Records\AbTests\AbTestRecord;
use Solspace\Freeform\Records\AbTests\AbTestVariantRecord;
use Solspace\Freeform\Records\Form\FormFieldRecord;
use Solspace\Freeform\Records\Form\FormLayoutRecord;
use Solspace\Freeform\Records\Form\FormRowRecord;
use Solspace\Freeform\Records\FormGroupsEntriesRecord;
use Solspace\Freeform\Records\FormGroupsRecord;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Records\Notifications\NotificationWrapperRecord;
use Solspace\Freeform\Records\NotificationTemplateRecord;
use Solspace\Freeform\Records\Rules\FieldRuleRecord;
use Solspace\Freeform\Records\Rules\RuleConditionRecord;
use Solspace\Freeform\Records\Rules\RuleRecord;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(Record::class)]
#[CoversClass(SoftRecord::class)]
#[CoversClass(SoftRecordQuery::class)]
#[CoversClass(SoftRelationQuery::class)]
class RecordFlipTest extends TestCase
{
    use UsesCraft6Container;

    protected function setUp(): void
    {
        Model::setConnectionResolver(app('db'));
        Model::setEventDispatcher(app('events'));

        foreach (['users', 'sites', 'assets'] as $coreTable) {
            if (!Schema::hasTable($coreTable)) {
                Schema::create($coreTable, static function (Blueprint $table): void {
                    $table->integer('id', true);
                });
            }
        }
        DB::table('sites')->insert(['id' => 1]);
        (new Install())->up();
    }

    public function testRelationsEagerLoadingJoinsAndOperatorsWorkOnRecords(): void
    {
        $form = FormRecord::create();
        $form->type = 'Standard';
        $form->name = 'Contact';
        $form->handle = 'contact';
        $form->metadata = '{}';
        self::assertTrue($form->save());
        self::assertNotEmpty($form->uid);
        self::assertFalse($form->isNewRecord);

        $layout = new FormLayoutRecord();
        $layout->formId = $form->id;
        self::assertTrue($layout->save());

        $row = new FormRowRecord();
        $row->formId = $form->id;
        $row->layoutId = $layout->id;
        $row->order = 0;
        self::assertTrue($row->save(false));

        $field = new FormFieldRecord();
        $field->formId = $form->id;
        $field->rowId = $row->id;
        $field->type = 'Email';
        $field->metadata = json_encode(['handle' => 'email', 'label' => 'Email']);
        self::assertTrue($field->save());

        // validateFormHandleUniqueness uses like + NOT operators + exists()
        $duplicateField = new FormFieldRecord();
        $duplicateField->formId = $form->id;
        $duplicateField->rowId = $row->id;
        $duplicateField->type = 'Email';
        $duplicateField->uid = 'other-uid';
        $duplicateField->metadata = json_encode(['handle' => 'email', 'label' => 'Dup']);
        self::assertFalse($duplicateField->validate());
        self::assertNotEmpty($duplicateField->getErrors('handle'));

        // Joins + asArray
        $rows = FormFieldRecord::find()
            ->select(['field.*', 'row.uid as rowUid'])
            ->alias('field')
            ->innerJoin(FormRowRecord::TABLE.' row', '[[row.id]] = [[field.rowId]]')
            ->andWhere(['field.formId' => $form->id])
            ->orderBy(['[[field.order]]' => \SORT_ASC])
            ->asArray()
            ->all()
        ;
        self::assertCount(1, $rows);
        self::assertSame($row->uid, $rows[0]['rowUid']);

        // Rules + nested eager loading (rule.conditions.field, field)
        $rule = new RuleRecord();
        $rule->combinator = 'and';
        self::assertTrue($rule->save());

        $condition = new RuleConditionRecord();
        $condition->ruleId = $rule->id;
        $condition->fieldId = $field->id;
        $condition->operator = '=';
        $condition->value = 'test';
        self::assertTrue($condition->save());

        $fieldRule = new FieldRuleRecord();
        $fieldRule->id = $rule->id;
        $fieldRule->fieldId = $field->id;
        $fieldRule->display = 'show';
        self::assertTrue($fieldRule->save());

        $existing = FieldRuleRecord::getExistingRules($form->id);
        self::assertArrayHasKey($rule->uid, $existing);
        $loaded = $existing[$rule->uid];
        self::assertTrue($loaded->relationLoaded('rule'));
        self::assertSame($rule->uid, $loaded->rule->uid);
        self::assertCount(1, $loaded->rule->conditions);
        self::assertSame($field->id, $loaded->rule->conditions[0]->field->id);

        // HasMany with orderBy (FormGroupsRecord) & ABTest variants
        $group = new FormGroupsRecord();
        $group->siteId = 1;
        $group->label = 'Primary';
        $group->order = 0;
        self::assertTrue($group->save(false));

        $entry = new FormGroupsEntriesRecord();
        $entry->groupId = $group->id;
        $entry->formId = $form->id;
        $entry->order = 1;
        self::assertTrue($entry->save(false));

        $loadedGroup = FormGroupsRecord::find()->with('entries')->where(['id' => $group->id])->one();
        self::assertCount(1, $loadedGroup->entries);
        self::assertSame($form->id, $loadedGroup->entries[0]->formId);

        // Subquery unwrapping in deleteAll / where (used by FormGroupsService::deleteById)
        $deletedCount = FormGroupsEntriesRecord::deleteAll([
            'formId' => $form->id,
            'groupId' => FormGroupsRecord::find()->select('id')->where(['siteId' => 1]),
        ]);
        self::assertSame(1, $deletedCount);

        // ABTest + variants
        $abTest = new AbTestRecord();
        $abTest->name = 'Test A';
        $abTest->handle = 'testA';
        self::assertTrue($abTest->save());

        $variant = new AbTestVariantRecord();
        $variant->abTestId = $abTest->id;
        $variant->formId = $form->id;
        $variant->weight = 100;
        self::assertTrue($variant->save(false));

        $abLoaded = AbTestRecord::find()->with('variants')->where(['id' => $abTest->id])->one();
        self::assertCount(1, $abLoaded->variants);

        // Scalar + PersistFormEvent compatibility
        self::assertSame(0, (int) FormRecord::find()->select('spamBlockCount')->where(['id' => $form->id])->scalar());
        $event = new PersistFormEvent(new \stdClass(), $form->id);
        $event->addFieldRecord($field);
        self::assertSame($field, $event->getFieldRecord($field->uid));
    }

    public function testValidationRulesIncludingWhenCompositeUniqueAndMatch(): void
    {
        $form1 = FormRecord::create();
        $form1->type = 'Standard';
        $form1->name = 'F1';
        $form1->handle = 'f1';
        $form1->metadata = '{}';
        self::assertTrue($form1->save());

        $form2 = FormRecord::create();
        $form2->type = 'Standard';
        $form2->name = 'F2';
        $form2->handle = 'f2';
        $form2->metadata = '{}';
        self::assertTrue($form2->save());

        $template = new NotificationTemplateRecord();
        $template->name = 'T1';
        $template->handle = 't1';
        $template->subject = 'Hi';
        $template->fromName = 'Admin';
        $template->fromEmail = 'admin@example.com';
        // Both bodyHtml and bodyText empty triggers conditional 'when' required
        self::assertFalse($template->validate());
        self::assertNotEmpty($template->getErrors('bodyHtml'));
        self::assertNotEmpty($template->getErrors('bodyText'));

        $template->bodyHtml = '<p>Hello</p>';
        $template->formId = $form1->id;
        self::assertTrue($template->save());

        // Same handle on different formId succeeds (composite targetAttribute)
        $otherForm = new NotificationTemplateRecord();
        $otherForm->setAttributes([
            'name' => 'T2',
            'handle' => 't1',
            'subject' => 'Hi',
            'fromName' => 'Admin',
            'fromEmail' => 'admin@example.com',
            'bodyHtml' => '<p>Hey</p>',
            'formId' => $form2->id,
        ], false);
        self::assertTrue($otherForm->validate());

        // Same handle + same formId fails composite unique
        $duplicate = new NotificationTemplateRecord();
        $duplicate->setAttributes($otherForm->getAttributes(), false);
        $duplicate->formId = $form1->id;
        self::assertFalse($duplicate->validate());
        self::assertNotEmpty($duplicate->getErrors('handle'));

        // Regex match validator on NotificationWrapperRecord
        $wrapper = new NotificationWrapperRecord();
        $wrapper->name = 'Wrap';
        $wrapper->handle = 'bad handle!';
        $wrapper->content = '{{ content }}';
        self::assertFalse($wrapper->validate());
        self::assertNotEmpty($wrapper->getErrors('handle'));
    }
}
