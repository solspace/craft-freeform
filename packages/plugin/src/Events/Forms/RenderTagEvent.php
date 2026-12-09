<?php

namespace Solspace\Freeform\Events\Forms;

use CraftCms\Cms\Support\Facades\HtmlStack;
use CraftCms\Cms\View\Enums\Position;
use Solspace\Freeform\Events\ArrayableEvent;
use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Attributes\Attributes;
use Solspace\Freeform\Library\Helpers\FileHelper;
use Solspace\Freeform\Library\Helpers\IsolatedTwig;
use Solspace\Freeform\Library\Helpers\ResourceUrlHelper;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Services\SettingsService;

class RenderTagEvent extends ArrayableEvent implements FormEventInterface
{
    public const POSITION_BEGINNING = 'beginning';
    public const POSITION_END = 'end';

    private const ELEMENT_SCRIPT = 'script';
    private const ELEMENT_STYLE = 'style';

    private static array $addedScriptCache = [];

    /** @var string[] */
    private array $chunks = [];

    private array $scripts = [];
    private array $styles = [];

    public function __construct(
        private Form $form,
        private bool $generateTag = true,
        private bool $collectScripts = false,
    ) {
        parent::__construct();
    }

    public function fields(): array
    {
        return ['form', 'chunks'];
    }

    public function getForm(): Form
    {
        return $this->form;
    }

    public function isGenerateTag(): bool
    {
        return $this->generateTag;
    }

    public function getChunks(): array
    {
        return $this->chunks;
    }

    public function getScripts(): array
    {
        return $this->scripts;
    }

    public function getStyles(): array
    {
        return $this->styles;
    }

    public function addChunk(string $chunk, array $variables = [], $position = self::POSITION_END): self
    {
        static $isolatedTwig;

        if (!empty($variables)) {
            if (null === $isolatedTwig) {
                $isolatedTwig = new IsolatedTwig();
            }

            $chunk = $isolatedTwig->render($chunk, $variables);
        }

        if (self::POSITION_BEGINNING === $position) {
            array_unshift($this->chunks, $chunk);

            return $this;
        }

        if (is_numeric($position)) {
            array_splice($this->chunks, $position, 0, $chunk);

            return $this;
        }

        $this->chunks[] = $chunk;

        return $this;
    }

    public function addScript(string $filePath, array $attributes = []): self
    {
        return $this->addLoadableElement($filePath, attributes: $attributes);
    }

    public function addStylesheet(string $filePath, array $attributes = []): self
    {
        return $this->addLoadableElement($filePath, self::ELEMENT_STYLE, $attributes);
    }

    public function getChunksAsString(): string
    {
        return StringHelper::implodeRecursively("\n", $this->chunks);
    }

    public function isScriptsDisabled(): bool
    {
        return !$this->form->isPreview() && $this->getSettingsService()->isManualScripts();
    }

    public function getSettingsService(): SettingsService
    {
        return Freeform::getInstance()->settings;
    }

    private function addLoadableElement(
        ?string $filePath = null,
        string $type = self::ELEMENT_SCRIPT,
        array $attributes = [],
    ): self {
        if ($this->form->isPreview()) {
            $path = realpath(FileHelper::isAbsolute($filePath) ? $filePath : __DIR__.'/../../Resources/'.$filePath);
            $root = realpath(__DIR__.'/../../Resources');
            if ($path && str_starts_with($path, $root.\DIRECTORY_SEPARATOR)) {
                // A file BOM becomes part of the first CSS selector when inlined.
                $content = preg_replace('/^\xEF\xBB\xBF/', '', file_get_contents($path));
                if (self::ELEMENT_SCRIPT === $type) {
                    $this->addChunk('<script>'.str_ireplace('</script', '<\/script', $content).'</script>');
                } else {
                    $this->addChunk('<style>'.str_ireplace('</style', '<\/style', $content).'</style>');
                }
            }

            return $this;
        }

        if ($this->isScriptsDisabled() && !$this->collectScripts) {
            return $this;
        }

        $isAbsolute = FileHelper::isAbsolute($filePath);
        if ($isAbsolute) {
            $fullPath = $filePath;
        } else {
            $fullPath = ResourceUrlHelper::alias('@freeform/Resources/'.$filePath);
        }

        if ($isAbsolute) {
            $chunk = ResourceUrlHelper::publishedUrl($fullPath, true);
        } else {
            $chunk = ResourceUrlHelper::publishedUrl('@freeform-resources', true, $filePath);
        }

        if (null === $chunk || '' === $chunk) {
            return $this;
        }

        match ($type) {
            self::ELEMENT_SCRIPT => $this->scripts[] = $chunk,
            self::ELEMENT_STYLE => $this->styles[] = $chunk,
        };

        $this->scripts = array_unique($this->scripts);
        $this->styles = array_unique($this->styles);

        if (\in_array($fullPath, self::$addedScriptCache, true)) {
            return $this;
        }

        self::$addedScriptCache[] = $fullPath;

        $insertLocation = $this->getSettingsService()->getSettingsModel()->scriptInsertLocation;
        $attributesObject = Attributes::fromArray($attributes);

        if (Settings::SCRIPT_INSERT_LOCATION_FORM === $insertLocation) {
            $tag = self::ELEMENT_SCRIPT === $type
                ? '<script type="text/javascript" src="%s"'.$attributesObject.'></script>'
                : '<link rel="stylesheet" type="text/css" href="%s"'.$attributesObject.' />';

            return $this->addChunk(\sprintf($tag, $chunk));
        }

        $options = $attributes;
        if (self::ELEMENT_SCRIPT === $type) {
            $options['position'] = Position::BodyEnd->value;
            HtmlStack::jsFile($chunk, $options);
        } else {
            HtmlStack::cssFile($chunk, $options);
        }

        return $this;
    }
}
