<?php

namespace Solspace\Freeform\Console\Commands\Concerns;

use Solspace\Freeform\Commands\BaseCommand;

/**
 * Craft 6 controller for Yii {@see BaseCommand::banner()}.
 */
trait PrintsConsoleBanner
{
    protected function banner(string $string): void
    {
        $size = \strlen($string) + 4;

        $this->line(str_repeat('=', $size));
        $this->line('= '.$string.' =');
        $this->line(str_repeat('=', $size));
        $this->newLine();
    }
}
