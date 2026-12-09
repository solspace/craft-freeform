<?php

namespace Solspace\Freeform\Tests\Services\Headless;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Services\Headless\HeadlessAccessService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(HeadlessAccessService::class)]
class HeadlessAccessServiceTest extends TestCase
{
    use UsesCraft6Container;

    #[TestWith([['exposeManifest' => true, 'allowSubmit' => true], true, true])]
    #[TestWith([['exposeManifest' => true, 'allowSubmit' => false], true, false])]
    #[TestWith([['exposeManifest' => false, 'allowSubmit' => true], false, true])]
    #[TestWith([['exposeManifest' => false, 'allowSubmit' => false], false, false])]
    #[TestWith([['exposeManifest' => true], true, false])]
    #[TestWith([['allowSubmit' => true], false, true])]
    #[TestWith([[], false, false])]
    #[TestWith([['publicAccess' => true], true, true])]
    #[TestWith([['publicAccess' => false], false, false])]
    #[TestWith([['publicAccess' => true, 'exposeManifest' => true, 'allowSubmit' => false], true, true])]
    #[TestWith([['publicAccess' => false, 'exposeManifest' => false, 'allowSubmit' => true], false, false])]
    #[TestWith([['publicAccess' => 'false', 'exposeManifest' => true, 'allowSubmit' => true], false, false])]
    #[TestWith([['publicAccess' => true], false, false, false])]
    public function testFormAccess(array $config, bool $canView, bool $canSubmit, bool $enabled = true): void
    {
        config()->set('craft.freeform.headless', [
            'enabled' => $enabled,
            'forms' => ['contact' => $config],
        ]);

        $form = $this->createStub(Form::class);
        $form->method('getHandle')->willReturn('contact');
        $access = new HeadlessAccessService();

        self::assertSame($canView, $access->canExposeManifest($form));
        self::assertSame($canSubmit, $access->canSubmit($form));
    }
}
