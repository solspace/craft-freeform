<?php

namespace Solspace\Freeform\Tests\Bundles\Mcp;

use Mcp\Exception\ToolCallException;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Mcp\WorkflowTools;
use Solspace\Freeform\Form\Form;

#[CoversNothing]
class NotificationTemplateTest extends TestCase
{
    public function testExistingTemplateCannotBeOverwrittenByInlineContent(): void
    {
        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage('Use either templateId or inline subject and body.');
        $method = new \ReflectionMethod(WorkflowTools::class, 'resolveTemplate');
        $method->invoke(null, $this->createStub(Form::class), 'Camp', 'staff', 'Subject', 'Body');
    }
}
