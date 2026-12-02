<?php

namespace Solspace\Freeform\Tests\Elements\Native;

use CraftCms\Cms\Element\Element;
use CraftCms\Cms\Element\Eloquent\EloquentElement;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Elements\Native\SubmissionSpikeElement;
use Solspace\Freeform\Elements\Native\SubmissionSpikeModel;
use Solspace\Freeform\Models\Eloquent\EloquentFlags;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

/**
 * Craft 6 vendor only (skipped on Craft 5). The `elements`/`elements_models`
 * query path is exercised against the real craft-6 DDEV DB in the documented smoke, not here.
 */
#[CoversClass(SubmissionSpikeElement::class)]
#[CoversClass(SubmissionSpikeModel::class)]
class SubmissionSpikeElementTest extends TestCase
{
    use UsesCraft6Container;

    protected function setUp(): void
    {
        if (!EloquentFlags::isSupported() || !trait_exists(UsesCraft6Container::class)) {
            $this->markTestSkipped('Craft 6 Eloquent stack not available.');
        }

        // Element::__construct() asks Cms::isInstalled(), which reads the `info` table; short-circuit it.
        Context::addHidden('craft.isInstalled', false);

        Model::setConnectionResolver(app('db'));
        Model::setEventDispatcher(app('events'));
        SubmissionSpikeModel::clearBootedModels();

        DB::connection()->getSchemaBuilder()->create('freeform_submissions', static function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('incrementalId');
            $table->integer('userId')->nullable();
            $table->integer('statusId')->nullable();
            $table->integer('formId');
            $table->string('token');
            $table->string('ip')->nullable();
            $table->text('sourceUrl')->nullable();
            $table->boolean('isSpam')->default(false);
            $table->boolean('isHidden')->default(false);
            $table->dateTime('dateCreated')->nullable();
            $table->dateTime('dateUpdated')->nullable();
            $table->string('uid')->nullable();
        });
    }

    protected function tearDown(): void
    {
        Context::forgetHidden('craft.isInstalled');
    }

    public function testExtendsTheNativeEloquentElementAndIsIntrospectable(): void
    {
        $class = SubmissionSpikeElement::class;

        self::assertTrue(is_subclass_of($class, EloquentElement::class));
        self::assertTrue(is_subclass_of($class, Element::class));
        self::assertSame('freeformSubmissionSpike', $class::refHandle());
        self::assertSame('Submission (native spike)', $class::displayName());
        self::assertNull($class::cpIndexUri(), 'spike must not claim a CP index');
        self::assertNull($class::cpNavItem(), 'spike must not add a nav item');
        self::assertFalse($class::hasTitles());
    }

    public function testModelColumnsBecomeElementAttributesExceptKeyAndTimestamps(): void
    {
        $class = SubmissionSpikeElement::class;

        self::assertSame('freeform_submissions', $class::newModel()->getTable());
        self::assertSame(
            ['incrementalId', 'userId', 'statusId', 'formId', 'token', 'ip', 'sourceUrl', 'isSpam', 'isHidden'],
            $class::modelAttributes(),
        );
        self::assertNotContains('id', $class::modelAttributes());
        self::assertNotContains('dateCreated', $class::modelAttributes());
    }

    public function testElementConstructsAndProxiesModelAttributes(): void
    {
        $element = new SubmissionSpikeElement();
        $element->token = 'abc';
        $element->formId = 3;
        $element->isSpam = true;

        self::assertSame('abc', $element->token);
        self::assertSame('abc', $element->getModel()->token);
        self::assertSame(3, $element->getModel()->formId);
        self::assertTrue($element->getModel()->isSpam);
        self::assertTrue($element->canGetProperty('token'));
        self::assertNull($element->id, 'unsaved element has no element id yet');
    }

    public function testDocumentsWhatItCannotModel(): void
    {
        self::assertStringContainsString(
            'freeform_submissions_',
            SubmissionSpikeElement::unmodelledStorage(),
        );
    }
}
