<?php

namespace Solspace\Freeform\Tests\Services;

use craft\services\Elements;
use craft\services\Search;
use CraftCms\Cms\Support\Facades\Search as SearchFacade;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Elements\SpamSubmission;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Layout\FormLayout;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Collections\FieldCollection;
use Solspace\Freeform\Services\IntegrationsQueueService;
use Solspace\Freeform\Services\SettingsService;
use Solspace\Freeform\Services\SpamSubmissionsService;
use Solspace\Freeform\Services\SubmissionsService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;
use yii\caching\ArrayCache;

#[CoversClass(SpamSubmissionsService::class)]
class SpamSubmissionsServiceTest extends TestCase
{
    use UsesCraft6Container;

    #[TestWith([true])]
    #[TestWith([false])]
    public function testAllowedSubmissionsAreIndexedBeforePostProcessingWhenEnabled(bool $updateSearchIndexes): void
    {
        $previousApp = \Craft::$app;
        $previousYiiApp = \Yii::$app;
        $layout = $this->createMock(FormLayout::class);
        $layout->method('getFields')->willReturn(new FieldCollection());
        $form = $this->createMock(Form::class);
        $form->method('getLayout')->willReturn($layout);
        $submission = $this->createMock(SpamSubmission::class);
        $submission->id = 123;
        $submission->isSpam = true;
        $submission->method('getForm')->willReturn($form);

        $elements = $this->createMock(Elements::class);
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
        $cache = $this->getMockBuilder(ArrayCache::class)->onlyMethods(['flush'])->getMock();
        $cache->expects(self::once())->method('flush')->willReturnCallback(static function () use ($updateSearchIndexes, &$indexed) {
            self::assertSame($updateSearchIndexes, $indexed, 'Clear cached search results after indexing.');

            return true;
        });
        $postProcessing = $this->createMock(SubmissionsService::class);
        $postProcessing->expects(self::once())->method('postProcessSubmission')->with($form, $submission)
            ->willReturnCallback(static function () use ($updateSearchIndexes, &$indexed) {
                self::assertSame($updateSearchIndexes, $indexed);
            })
        ;
        $queue = $this->createMock(IntegrationsQueueService::class);
        $queue->expects(self::once())->method('deleteTasksBySubmissionId')->with(123);
        $plugin = $this->getMockBuilder(Freeform::class)->disableOriginalConstructor()->onlyMethods(['__get'])->getMock();
        app()->instance(Freeform::class, $plugin);
        $plugin->method('__get')->willReturnMap([['integrationsQueue', $queue], ['submissions', $postProcessing]]);
        SearchFacade::swap($search);
        Cache::swap(new class($cache) {
            public function __construct(private ArrayCache $cache) {}

            public function flush(): bool
            {
                return $this->cache->flush();
            }
        });
        \Craft::$app = \Yii::$app = new class($elements, $search, $cache, $plugin) {
            public array $loadedModules;

            public function __construct(public Elements $elements, private Search $search, public ArrayCache $cache, Freeform $plugin)
            {
                $this->loadedModules = [Freeform::class => $plugin];
            }

            public function getSearch(): Search
            {
                return $this->search;
            }
        };

        try {
            $settings = $this->createMock(SettingsService::class);
            $settings->method('isUpdateSearchIndexes')->willReturn($updateSearchIndexes);
            $service = $this->getMockBuilder(SpamSubmissionsService::class)->onlyMethods(['getSettingsService', 'convertToSubmission'])->getMock();
            $service->method('getSettingsService')->willReturn($settings);
            $service->expects(self::once())->method('convertToSubmission')->with($submission)->willReturnCallback(static function () use (&$converted) {
                $converted = true;
            });

            self::assertTrue($service->allowSpamSubmission($submission));
        } finally {
            \Craft::$app = $previousApp;
            \Yii::$app = $previousYiiApp;
        }
    }
}
