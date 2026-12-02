<?php

namespace Solspace\Freeform\Jobs;

use Solspace\Freeform\Freeform;
use Solspace\Freeform\Services\QueuedFormGenerationService;

class GenerateFormJob extends FreeformJob
{
    public string $generationId = '';

    public function __construct(array $config = [])
    {
        parent::__construct($config);
        $this->timeout = 240;
    }

    public function execute($queue): void
    {
        app(QueuedFormGenerationService::class)->execute($this->generationId);
    }

    protected function defaultDescription(): string
    {
        return Freeform::t('Freeform: Generating form with AI');
    }
}
