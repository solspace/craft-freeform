<?php

namespace Solspace\Freeform\Tests\Services;

use CraftCms\Cms\Element\ElementCaches;
use CraftCms\Cms\Element\Elements;
use CraftCms\Cms\Search\Search;
use CraftCms\DependencyAwareCache\Dependency\TagDependency;
use CraftCms\DependencyAwareCache\DependencyAwareCacheManager;
use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Elements\SpamSubmission;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Layout\FormLayout;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Collections\FieldCollection;
use Solspace\Freeform\Services\IntegrationsQueueService;
use Solspace\Freeform\Services\SettingsService;
use Solspace\Freeform\Services\SpamSubmissionsService;
use Solspace\Freeform\Services\SubmissionsService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(SpamSubmissionsService::class)]
class SpamSubmissionsServiceTest extends TestCase
{
    use UsesCraft6Container;

    #[TestWith([true])]
    #[TestWith([false])]
    public function testAllowedSubmissionsAreIndexedBeforePostProcessingWhenEnabled(bool $updateSearchIndexes): void
    {
        $layout = $this->createMock(FormLayout::class);
        $layout->method('getFields')->willReturn(new FieldCollection());
        $form = $this->createMock(Form::class);
        $form->method('getLayout')->willReturn($layout);
        $submission = $this->createMock(SpamSubmission::class);
        $submission->id = 123;
        $submission->isSpam = true;
        $submission->method('getForm')->willReturn($form);

        $elements = $this->getMockBuilder(Elements::class)->disableOriginalConstructor()->onlyMethods(['saveElement'])->getMock();
        $elements->expects(self::once())->method('saveElement')
            ->with($submission, false, false, false)
            ->willReturn(true)
        ;
        $indexed = false;
        $converted = false;
        $search = $this->createMock(Search::class);
        $search->expects($updateSearchIndexes ? self::once() : self::never())
            ->method('indexElementAttributes')->with($submission)
            ->willReturnCallback(static function () use ($submission, &$converted, &$indexed) {
                self::assertFalse($submission->isSpam);
                self::assertTrue($converted);
                $indexed = true;

                return true;
            })
        ;
        config(['cache.default' => 'array', 'cache.stores.array' => ['driver' => 'array']]);
        $manager = new DependencyAwareCacheManager(app());
        Cache::swap($manager);
        DB::connection()->setTransactionManager(new DatabaseTransactionsManager());
        $cache = $manager->store();
        $cache->put('unrelated', 'warm');
        $cache->put('spam-list', [123], dependency: new TagDependency('element::'.SpamSubmission::class));
        $cache->put('submission-list', [], dependency: new TagDependency('element::'.Submission::class));
        $cache->put('submission-search', [], dependency: new TagDependency([
            'element::'.Submission::class, 'element-search-query::'.Submission::class,
        ]));
        $postProcessing = $this->createMock(SubmissionsService::class);
        $postProcessing->expects(self::once())->method('postProcessSubmission')->with($form, $submission)
            ->willReturnCallback(static function () use ($updateSearchIndexes, &$indexed, $cache) {
                self::assertSame($updateSearchIndexes, $indexed);
                self::assertNull($cache->get('spam-list'));
                self::assertNull($cache->get('submission-list'));
                self::assertNull($cache->get('submission-search'));
                self::assertSame('warm', $cache->get('unrelated'));
            })
        ;
        $queue = $this->createMock(IntegrationsQueueService::class);
        $queue->expects(self::once())->method('deleteTasksBySubmissionId')->with(123);
        $plugin = $this->getMockBuilder(Freeform::class)->disableOriginalConstructor()->onlyMethods(['__get'])->getMock();
        app()->instance(Freeform::class, $plugin);
        $plugin->method('__get')->willReturnMap([['integrationsQueue', $queue], ['submissions', $postProcessing]]);
        app()->instance(Search::class, $search);
        app()->instance(Elements::class, $elements);
        app()->instance(ElementCaches::class, app()->build(ElementCaches::class));

        $settings = $this->createMock(SettingsService::class);
        $settings->method('isUpdateSearchIndexes')->willReturn($updateSearchIndexes);
        $service = $this->getMockBuilder(SpamSubmissionsService::class)->onlyMethods(['getSettingsService', 'convertToSubmission'])->getMock();
        $service->method('getSettingsService')->willReturn($settings);
        $service->expects(self::once())->method('convertToSubmission')->with($submission)->willReturnCallback(static function () use (&$converted) {
            $converted = true;
        });

        self::assertTrue($service->allowSpamSubmission($submission));
    }
}
