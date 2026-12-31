<?php

/**
 * Freeform for Craft CMS.
 *
 * @author        Solspace, Inc.
 * @copyright     Copyright (c) 2008-2026, Solspace, Inc.
 *
 * @see           https://docs.solspace.com/craft/freeform
 *
 * @license       https://docs.solspace.com/license-agreement
 */

namespace Solspace\Freeform\Fields\Implementations;

use CraftCms\Cms\Asset\AssetsHelper;
use CraftCms\Cms\Asset\Elements\Asset;
use CraftCms\Cms\Element\Queries\AssetQuery;
use CraftCms\Cms\Gql\Interfaces\Elements\Asset as FileUploadType;
use CraftCms\Cms\Support\Facades\I18N;
use CraftCms\Cms\Support\Html;
use GraphQL\Type\Definition\Type as GQLType;
use Solspace\Freeform\Attributes\Field\Type;
use Solspace\Freeform\Attributes\Property\DefaultValue;
use Solspace\Freeform\Attributes\Property\Implementations\Files\FileKindsOptionsGenerator;
use Solspace\Freeform\Attributes\Property\Input;
use Solspace\Freeform\Attributes\Property\Limitation;
use Solspace\Freeform\Attributes\Property\VisibilityFilter;
use Solspace\Freeform\Bundles\GraphQL\Types\Inputs\FileUploadInputType;
use Solspace\Freeform\Fields\AbstractField;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use Solspace\Freeform\Fields\Interfaces\EncryptionInterface;
use Solspace\Freeform\Fields\Interfaces\FileUploadInterface;
use Solspace\Freeform\Fields\Interfaces\MultiValueInterface;
use Solspace\Freeform\Fields\Interfaces\NoEmailPresenceInterface;
use Solspace\Freeform\Fields\Interfaces\SkipGibberishCheckInterface;
use Solspace\Freeform\Fields\Traits\EncryptionTrait;
use Solspace\Freeform\Fields\Traits\FileUploadTrait;
use Solspace\Freeform\Fields\Traits\UploadLocationTwigTrait;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\FileUploadPreviewHelper;
use Solspace\Freeform\Services\FilesService;
use Solspace\Freeform\Services\SampleFileService;
use Twig\Markup;

use function CraftCms\Cms\template;

#[Type(
    name: 'File Upload',
    typeShorthand: 'file',
    iconPath: __DIR__.'/Icons/file-upload.svg',
    previewTemplatePath: __DIR__.'/PreviewTemplates/file-upload.ejs',
)]
class FileUploadField extends AbstractField implements MultiValueInterface, FileUploadInterface, EncryptionInterface, NoEmailPresenceInterface, SkipGibberishCheckInterface
{
    use EncryptionTrait;

    use FileUploadTrait;
    use UploadLocationTwigTrait;

    public const DEFAULT_MAX_FILESIZE_KB = 2048;
    public const DEFAULT_FILE_COUNT = 1;

    #[Input\Boolean(
        label: 'Sample data',
        instructions: 'Show a sample file for testing. Sample files are ignored on submission.',
    )]
    protected bool $sampleData = false;

    #[Limitation('props.file', 'fileKinds')]
    #[DefaultValue('props.file.fileKinds')]
    #[Input\Checkboxes(
        label: 'File Kinds',
        instructions: 'Select the file kinds that are allowed to be uploaded.',
        order: 3,
        selectAll: true,
        columns: 2,
        options: FileKindsOptionsGenerator::class,
    )]
    protected array $fileKinds = ['image'];

    #[Limitation('props.file', 'maxFileSizeKB')]
    #[DefaultValue('props.file.maxFileSizeKB')]
    #[Input\Integer(
        label: 'Maximum File Size',
        order: 4,
        unit: 'KB',
    )]
    protected int $maxFileSizeKB = self::DEFAULT_MAX_FILESIZE_KB;

    #[Limitation('props.file', 'count')]
    #[DefaultValue('props.file.count')]
    #[Input\Integer(
        label: 'Max Files',
        unit: 'files',
    )]
    protected int $fileCount = self::DEFAULT_FILE_COUNT;

    #[Limitation('props.file', 'showUploadRequirements')]
    #[DefaultValue('props.file.showUploadRequirements')]
    #[Input\Boolean(
        label: 'Show Upload Requirements',
        instructions: 'Display the allowed file kinds, maximum number of files, and maximum size beneath the upload field.',
        order: 5,
    )]
    protected bool $showUploadRequirements = false;

    #[Limitation('props.file', 'optimizeImages')]
    #[DefaultValue('props.file.optimizeImages')]
    #[Input\Boolean(
        label: 'Optimize Photos',
        instructions: 'Convert JPG, PNG, WebP and HEIC/HEIF photos to smaller JPEGs before storing them. Transparency is replaced with white and photo metadata is removed. HEIC/HEIF requires Imagick with HEIC support. The upload size limit still applies to the original file. GD requires the EXIF extension for JPEG orientation.',
        order: 50,
    )]
    protected bool $optimizeImages = false;

    #[VisibilityFilter('Boolean(properties.optimizeImages)')]
    #[Limitation('props.file', 'imageMaxDimension')]
    #[DefaultValue('props.file.imageMaxDimension')]
    #[Input\Integer(label: 'Maximum Photo Dimension', instructions: 'Maximum width or height in pixels, from 320 to 8000. Photos are never enlarged.', order: 51)]
    protected int $imageMaxDimension = 2000;

    #[VisibilityFilter('Boolean(properties.optimizeImages)')]
    #[Limitation('props.file', 'imageQuality')]
    #[DefaultValue('props.file.imageQuality')]
    #[Input\Integer(label: 'JPEG Quality', instructions: 'JPEG quality from 40 to 95. Lower values produce smaller files.', order: 52)]
    protected int $imageQuality = 85;

    #[VisibilityFilter('Boolean(properties.optimizeImages)')]
    #[Limitation('props.file', 'imageMaxSizeKB')]
    #[DefaultValue('props.file.imageMaxSizeKB')]
    #[Input\Integer(label: 'Maximum Optimized Photo Size', instructions: 'Maximum size of each saved JPEG in KB, from 64 to 16384. Quality and dimensions are reduced further when needed.', order: 53)]
    protected int $imageMaxSizeKB = 2048;

    /**
     * Cache for handles meant for preventing duplicate file uploads when calling::validate() and::uploadFile()
     * Stores the assetID once as value for handle key.
     */
    private static array $filesUploaded = [];

    /**
     * Contains any errors for a given upload field.
     */
    private static array $filesUploadedErrors = [];

    public function isOptimizeImages(): bool
    {
        return $this->optimizeImages;
    }

    public function getImageMaxDimension(): int
    {
        return max(320, min(8000, $this->imageMaxDimension));
    }

    public function getImageQuality(): int
    {
        return max(40, min(95, $this->imageQuality));
    }

    public function getImageMaxSizeKB(): int
    {
        return max(64, min(16384, $this->imageMaxSizeKB));
    }

    public function isSampleDataEnabled(): bool
    {
        return $this->sampleData;
    }

    public function getSampleFileDescriptor(): ?array
    {
        return (new SampleFileService())->createDescriptor($this);
    }

    public function getType(): string
    {
        return self::TYPE_FILE;
    }

    public function setValue(mixed $value): FieldInterface
    {
        if ($value instanceof Asset) {
            $value = $value->id;
        }

        if (!\is_array($value)) {
            if (null === $value) {
                $value = [];
            } else {
                $value = [$value];
            }
        }

        $this->value = $value;

        return $this;
    }

    public function getAssets(): AssetQuery
    {
        $query = Asset::find();

        if ($this->getValue()) {
            $query->id($this->getValue());
        } else {
            $query->id(-99999)->limit(0);
        }

        return $query;
    }

    public function getFileKinds(): array
    {
        return $this->fileKinds;
    }

    public function getMaxFileSizeKB(): int
    {
        return $this->maxFileSizeKB ?: self::DEFAULT_MAX_FILESIZE_KB;
    }

    public function getMaxFileSizeBytes(): int
    {
        return $this->getMaxFileSizeKB() * 1024;
    }

    public function getFileCount(): int
    {
        return $this->fileCount <= 1 ? self::DEFAULT_FILE_COUNT : $this->fileCount;
    }

    public function isShowUploadRequirements(): bool
    {
        return $this->showUploadRequirements;
    }

    public function getUploadRequirementsText(): string
    {
        if (!$this->isShowUploadRequirements()) {
            return '';
        }

        $allowedKinds = AssetsHelper::getAllowedFileKinds();
        $count = $this->getFileCount();
        $single = 1 === $count;
        $kindNames = [
            'image' => $single ? Freeform::t('image') : Freeform::t('images'),
            'pdf' => $single ? 'PDF' : Freeform::t('PDFs'),
            'audio' => $single ? Freeform::t('audio file') : Freeform::t('audio files'),
            'video' => $single ? Freeform::t('video') : Freeform::t('videos'),
        ];
        $kinds = array_values(array_intersect($this->getFileKinds(), array_keys($allowedKinds)));
        $names = array_map(static fn (string $kind) => $kindNames[$kind] ?? \CraftCms\Cms\t($allowedKinds[$kind]['label'], [], 'app'), $kinds);
        $types = $names[0] ?? '';
        if (\count($names) > 1) {
            $last = array_pop($names);
            $types = Freeform::t('{first} or {last}', ['first' => implode(', ', $names), 'last' => $last]);
        }

        $kilobytes = $this->getMaxFileSizeKB();
        $formatter = new \NumberFormatter(I18N::getLocale()->id, \NumberFormatter::DECIMAL);
        // Use MB when the limit can be shown exactly with at most two decimal places.
        if ($kilobytes >= 1024 && 0 === $kilobytes % 256) {
            $megabytes = $kilobytes / 1024;
            $decimals = match (true) {
                0 === $kilobytes % 1024 => 0,
                0 === $kilobytes % 512 => 1,
                default => 2,
            };
            $formatter->setAttribute(\NumberFormatter::FRACTION_DIGITS, $decimals);
            $size = Freeform::t('{size} MB', ['size' => $formatter->format($megabytes)]);
        } else {
            $size = Freeform::t('{size} KB', ['size' => $formatter->format($kilobytes, \NumberFormatter::TYPE_INT64)]);
        }

        if ($types && !array_diff($kinds, array_keys($kindNames))) {
            return $single
                ? Freeform::t('Upload one {types} up to {size}.', ['types' => $types, 'size' => $size])
                : Freeform::t('Upload up to {count} {types}, {size} each.', ['count' => $count, 'types' => $types, 'size' => $size]);
        }

        $requirements = $single
            ? Freeform::t('Upload one file up to {size}.', ['size' => $size])
            : Freeform::t('Upload up to {count} files, {size} each.', ['count' => $count, 'size' => $size]);

        return $types ? $requirements.' '.Freeform::t('Accepted formats are {types}.', ['types' => $types]) : $requirements;
    }

    public function renderUploadRequirements(): Markup
    {
        return $this->renderRaw($this->getUploadRequirementsHtml());
    }

    public function getInputHtml(): string
    {
        if ($this->getParentField() instanceof RepeaterField && false === $this->getParameters()->useCustomAttributes) {
            return template('freeform/submissions/fields/file', [
                'field' => $this,
                'repeaterUpload' => true,
                'uploadPreviews' => FileUploadPreviewHelper::getPreviews($this->getValue()),
            ]);
        }

        $preview = '';
        $assets = $this->getAssets()->all();
        if (!empty($assets)) {
            $items = '';

            foreach ($assets as $asset) {
                if ($asset->kind === 'image') {
                    $items .= Html::tag('img', '', [
                        'src' => FilesService::getThumbnailUrl($asset, [
                            'width' => 150,
                            'height' => 150,
                            'mode' => 'crop',
                        ]),
                        'alt' => Html::encode($asset->filename),
                    ]);
                } else {
                    $items .= Html::tag('span', Html::encode($asset->filename));
                }
            }

            $preview = Html::tag('div', $items, [
                'class' => 'form-input-asset-files',
            ]);
        }

        $attributes = $this->getAttributes()
            ->getInput()
            ->clone()
            ->setIfEmpty('name', $this->getHandle().'[]')
            ->setIfEmpty('type', 'file')
            ->setIfEmpty('id', $this->getIdAttribute())
            ->set('multiple', $this->getFileCount() > 1)
            ->set($this->getRequiredAttribute())
        ;

        if ($this->isShowUploadRequirements()) {
            $attributes->append('aria-describedby', $this->getIdAttribute().'-upload-requirements');
        }

        $sample = $this->getSampleFileDescriptor();
        if ($sample) {
            $attributes->set('data-freeform-sample-file', json_encode($sample, \JSON_THROW_ON_ERROR));
        }

        $input = Html::tag(
            $attributes->getTag('input'),
            '',
            $attributes->toHtmlTagArray(['field' => $this])
        );

        return $preview.$input.($this->parameters->uploadRequirementsInInput === false ? '' : $this->getUploadRequirementsHtml());
    }

    public function getContentGqlType(): array|GQLType
    {
        return GQLType::listOf(FileUploadType::getType());
    }

    public function getContentGqlMutationArgumentType(): array|GQLType
    {
        $description = $this->getContentGqlDescription();

        if (1 === $this->getFileCount()) {
            $description[] = 'Only 1 file can be uploaded at once.';
        } else {
            $description[] = 'Multiple files can be uploaded at once.';
        }

        $description[] = 'File types include '.implode(', ', $this->getFileKinds()).'.';
        $description[] = 'Max file size is '.$this->getMaxFileSizeKB().'KB.';

        $description = implode("\n", $description);

        return [
            'name' => $this->getContentGqlHandle(),
            'type' => FileUploadInputType::getType(),
            'description' => trim($description),
        ];
    }

    protected function getUploadRequirementsHtml(): string
    {
        if (!$this->isShowUploadRequirements()) {
            return '';
        }

        $instructionClass = $this->getAttributes()->getInstructions()->get('class', '');

        return Html::tag('div', Html::encode($this->getUploadRequirementsText()), [
            'id' => $this->getIdAttribute().'-upload-requirements',
            'class' => trim('freeform-upload-requirements '.$instructionClass),
            'style' => $instructionClass ? null : 'margin-top: 0.375em; margin-bottom: 0; font-size: 0.875em; line-height: 1.4;',
        ]);
    }
}
