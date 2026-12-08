<?php

namespace Solspace\Freeform\Form\Settings\Implementations;

use Solspace\Freeform\Attributes\Form\SettingNamespace;
use Solspace\Freeform\Attributes\Property\DefaultValue;
use Solspace\Freeform\Attributes\Property\Edition;
use Solspace\Freeform\Attributes\Property\Implementations\Attributes\FormAttributesTransformer;
use Solspace\Freeform\Attributes\Property\Input;
use Solspace\Freeform\Attributes\Property\Limitation;
use Solspace\Freeform\Attributes\Property\Middleware;
use Solspace\Freeform\Attributes\Property\Section;
use Solspace\Freeform\Attributes\Property\Translatable;
use Solspace\Freeform\Attributes\Property\Validators;
use Solspace\Freeform\Attributes\Property\ValueGenerator;
use Solspace\Freeform\Attributes\Property\ValueTransformer;
use Solspace\Freeform\Attributes\Property\VisibilityFilter;
use Solspace\Freeform\Fields\Interfaces\BooleanInterface;
use Solspace\Freeform\Form\Settings\Implementations\Options\FormattingTemplateOptions;
use Solspace\Freeform\Form\Settings\Implementations\Options\FormStatusOptions;
use Solspace\Freeform\Form\Settings\Implementations\Options\FormTypeOptions;
use Solspace\Freeform\Form\Settings\Implementations\Options\SiteOptions;
use Solspace\Freeform\Form\Settings\Implementations\ValueGenerators\DefaultTemplateGenerator;
use Solspace\Freeform\Form\Settings\Implementations\ValueGenerators\RandomColorGenerator;
use Solspace\Freeform\Form\Settings\Implementations\ValueGenerators\SiteValueGenerator;
use Solspace\Freeform\Form\Settings\SettingsNamespace;
use Solspace\Freeform\Form\Types\Regular;
use Solspace\Freeform\Library\Attributes\FormAttributesCollection;

#[SettingNamespace(
    'General',
    order: 1,
)]
class GeneralSettings extends SettingsNamespace
{
    private const SECTION_GENERAL = 'general';
    private const SECTION_DATA_STORAGE = 'data-storage';
    private const SECTION_DESIGN = 'design';

    #[Translatable]
    #[Section(
        self::SECTION_GENERAL,
        label: 'General',
        icon: __DIR__.'/Icons/'.self::SECTION_GENERAL.'.svg',
        order: 1,
    )]
    #[Input\Text(
        label: 'Form Name',
        instructions: 'Enter a name for this form.',
        order: 1,
        placeholder: 'My Form',
    )]
    #[Middleware('injectInto', [
        'target' => 'handle',
        'camelize' => true,
        'transliterate' => true,
        'bypassConditions' => [['name' => 'isNew', 'isTrue' => false]],
    ])]
    #[Validators\Required]
    public string $name = '';

    #[Section(self::SECTION_GENERAL)]
    #[Limitation('settings.tab.general.handle')]
    #[Input\Text(
        label: 'Form Handle',
        instructions: 'Enter a name for this form that will be referred to in your templates.',
        order: 2,
        placeholder: 'myHandle',
    )]
    #[Middleware('handle')]
    #[Validators\Required]
    #[Validators\Handle]
    #[Validators\Length(100)]
    public string $handle = '';

    #[Section(self::SECTION_GENERAL)]
    #[Limitation('settings.tab.general.type')]
    #[Validators\Required]
    #[DefaultValue('settings.general.formType')]
    #[Input\Select(
        label: 'Form Type',
        instructions: 'Select the type of form this is.',
        order: 3,
        options: FormTypeOptions::class,
    )]
    public string $type = Regular::class;

    #[Section(self::SECTION_GENERAL)]
    #[ValueGenerator(SiteValueGenerator::class)]
    #[VisibilityFilter('Boolean(context.config.sites.enabled)')]
    #[Input\Checkboxes(
        label: 'Sites',
        instructions: 'Select the sites where this form should be available.',
        order: 4,
        selectAll: true,
        options: SiteOptions::class,
    )]
    public array $sites = [];

    #[Section(self::SECTION_GENERAL)]
    #[Limitation('settings.tab.general.translations')]
    #[VisibilityFilter('Boolean(context.config.sites.enabled)')]
    #[Input\Boolean(
        label: 'Translatable',
        instructions: 'Enable translations per site for this form.',
        order: 5,
    )]
    public bool $translations = false;

    #[Section(self::SECTION_GENERAL)]
    #[Limitation('settings.tab.general.submissionTitle')]
    #[Validators\Required]
    #[DefaultValue('settings.general.submissionTitle')]
    #[Input\Text(
        instructions: 'How the titles of submissions should be auto-generated for this form.',
        order: 6,
    )]
    public ?string $submissionTitle = null;

    #[Section(self::SECTION_GENERAL)]
    #[Limitation('settings.tab.general.formattingTemplate')]
    #[ValueGenerator(DefaultTemplateGenerator::class)]
    #[DefaultValue('settings.general.formattingTemplate')]
    #[Input\Select(
        label: 'Formatting Template',
        instructions: 'Select a formatting template to be used when rendering this form.',
        order: 7,
        emptyOption: 'No Formatting Template (not recommended)',
        options: FormattingTemplateOptions::class,
    )]
    public ?string $formattingTemplate = null;

    #[Section(self::SECTION_GENERAL)]
    #[Edition(Edition::PRO)]
    #[Input\Boolean(
        label: 'Customize Form Background',
        instructions: 'Set a background color for the rendered form and Preview. The Layout canvas and input styles stay unchanged.',
        order: 8,
    )]
    public bool $customizeBackground = false;

    #[Section(self::SECTION_GENERAL)]
    #[Edition(Edition::PRO)]
    #[VisibilityFilter('Boolean(customizeBackground)')]
    #[Input\ColorPicker(
        label: 'Form Background Color',
        order: 9,
    )]
    public string $backgroundColor = '#ffffff';

    #[Section(
        self::SECTION_DESIGN,
        label: 'Component Design',
        icon: __DIR__.'/Icons/design.svg',
        order: 2,
    )]
    #[Input\ColorPicker(label: 'Accent Color', instructions: 'Shared accent for styled components. Individual components can override it.', order: 1)]
    public string $componentAccentColor = '#6d28d9';

    #[Section(self::SECTION_DESIGN)]
    #[Input\ColorPicker(label: 'Text on Accent', instructions: 'Text color on bold component backgrounds and accent buttons.', order: 2)]
    public string $componentAccentTextColor = '#ffffff';

    #[Section(self::SECTION_DESIGN)]
    #[Input\ColorPicker(label: 'Surface Color', instructions: 'Background of styled components.', order: 2)]
    public string $componentSurfaceColor = '#f5f3ff';

    #[Section(self::SECTION_DESIGN)]
    #[Input\ColorPicker(label: 'Text Color', order: 3)]
    public string $componentTextColor = '#2e1065';

    #[Section(self::SECTION_DESIGN)]
    #[Input\Select(label: 'Spacing', order: 4, options: ['compact' => 'Compact', 'comfortable' => 'Comfortable', 'spacious' => 'Spacious'])]
    public string $componentSpacing = 'comfortable';

    #[Section(self::SECTION_DESIGN)]
    #[Input\Select(label: 'Corners', order: 5, options: ['square' => 'Square', 'soft' => 'Soft', 'rounded' => 'Rounded'])]
    public string $componentCorners = 'soft';

    #[Translatable]
    #[Section(self::SECTION_GENERAL)]
    #[Input\Textarea(
        label: 'Form Description',
        instructions: 'Enter a description or notes for this form.',
        order: 10,
    )]
    public string $description = '';

    #[Section(self::SECTION_GENERAL)]
    #[ValueGenerator(RandomColorGenerator::class)]
    #[Input\ColorPicker(
        label: 'Form Color',
        instructions: 'Choose a color for this form (generally used in the control panel).',
        order: 11,
    )]
    public string $color = '';

    #[Section(self::SECTION_GENERAL)]
    #[Validators\IconName]
    #[Input\IconPicker(
        label: 'Form Icon',
        instructions: 'Choose an icon for this form in the control panel.',
        order: 12,
    )]
    public string $icon = '';

    #[Section(self::SECTION_GENERAL)]
    #[VisibilityFilter('Boolean(context.config.metadata.freeform.canManageHtmlEmbeds)')]
    #[Input\Boolean(
        label: 'Allow HTML Embeds',
        instructions: 'Allow this form to be loaded from a public embed URL. Save the form to apply changes. Enable only for forms intended to be publicly accessible.',
        order: 13,
    )]
    public bool $allowHtmlEmbeds = false;

    #[Section(self::SECTION_GENERAL)]
    #[Input\Boolean(
        label: 'Public Headless Access',
        instructions: 'Allow visitors to view and submit this form through the headless API.',
        order: 12,
    )]
    public bool $allowHeadlessAccess = false;

    #[VisibilityFilter('Boolean(context.config.metadata.freeform.canManageHtmlEmbeds)')]
    #[Input\Textarea(
        label: 'Stylesheet URLs (CSS)',
        instructions: 'One HTTPS file URL per line. Leave blank if no additional styles are needed.',
        placeholder: 'https://example.com/assets/site.css',
    )]
    public string $previewCssUrls = '';

    #[VisibilityFilter('Boolean(context.config.metadata.freeform.canManageHtmlEmbeds)')]
    #[Input\Textarea(
        label: 'Script URLs (JavaScript)',
        instructions: 'One HTTPS file URL per line, in loading order. Use trusted scripts only.',
        placeholder: 'https://example.com/assets/site.js',
    )]
    public string $previewJsUrls = '';

    #[Section(self::SECTION_GENERAL)]
    #[Limitation('settings.tab.general.attributes')]
    #[ValueTransformer(FormAttributesTransformer::class)]
    #[Input\Attributes(
        instructions: 'Add attributes to your form elements.',
        tabs: [
            [
                'handle' => 'form',
                'label' => 'Form',
                'previewTag' => 'form',
            ],
            [
                'handle' => 'row',
                'label' => 'Row',
                'previewTag' => 'div',
            ],
            [
                'handle' => 'success',
                'label' => 'Success',
                'previewTag' => 'div',
            ],
            [
                'handle' => 'errors',
                'label' => 'Errors',
                'previewTag' => 'ul',
            ],
        ]
    )]
    public FormAttributesCollection $attributes;

    #[Section(
        self::SECTION_DATA_STORAGE,
        label: 'Data Storage',
        icon: __DIR__.'/Icons/'.self::SECTION_DATA_STORAGE.'.svg',
        order: 3,
    )]
    #[DefaultValue('settings.dataStorage.storeData')]
    #[Input\Boolean(
        label: 'Store Submitted Data for this Form',
        instructions: 'All submissions users make on this form will be stored in the database.',
        order: 1,
    )]
    public bool $storeData = true;

    #[Section(self::SECTION_DATA_STORAGE)]
    #[DefaultValue('settings.dataStorage.defaultStatus')]
    #[Validators\Required]
    #[Input\Select(
        instructions: 'Select the default status for each submission of this form.',
        order: 2,
        options: FormStatusOptions::class,
    )]
    public ?int $defaultStatus = null;

    #[Section(self::SECTION_DATA_STORAGE)]
    #[DefaultValue('settings.dataStorage.collectIp')]
    #[Input\Boolean(
        label: 'Collect IP Addresses',
        instructions: 'Collect and store each users IP address when submitting the form.',
        order: 3,
    )]
    public bool $collectIpAddresses = true;

    #[Section(self::SECTION_DATA_STORAGE)]
    #[Input\Boolean(
        label: 'Allow Users to Opt-in',
        instructions: 'Allow users to choose whether they want their submission data stored in the database.',
        order: 4,
    )]
    public bool $allowUsersToOptIn = false;

    #[Section(self::SECTION_DATA_STORAGE)]
    #[VisibilityFilter('Boolean(allowUsersToOptIn)')]
    #[Input\Field(
        label: 'Opt-in Checkbox',
        instructions: 'Select the checkbox field that will act as the opt-in for the user submitting the form.',
        order: 5,
        emptyOption: 'Please select a field...',
        implements: [BooleanInterface::class],
    )]
    public ?string $optInCheckbox = null;

    public function __construct()
    {
        $this->attributes = new FormAttributesCollection();
    }

    public function getBackgroundColor(): ?string
    {
        if (!$this->customizeBackground) {
            return null;
        }

        $color = trim($this->backgroundColor);

        return 'transparent' === $color || preg_match('/^#(?:[a-f0-9]{3}|[a-f0-9]{6})$/i', $color) ? $color : null;
    }

    /** @return array{accent: string, accentText: string, surface: string, text: string, spacing: string, corners: string} */
    public function getComponentDesign(): array
    {
        $color = static fn (string $value, string $fallback): string => preg_match('/^#(?:[a-f0-9]{3}|[a-f0-9]{6})$/iD', $value) ? $value : $fallback;

        return [
            'accent' => $color($this->componentAccentColor, '#6d28d9'),
            'accentText' => $color($this->componentAccentTextColor, '#ffffff'),
            'surface' => $color($this->componentSurfaceColor, '#f5f3ff'),
            'text' => $color($this->componentTextColor, '#2e1065'),
            'spacing' => \in_array($this->componentSpacing, ['compact', 'comfortable', 'spacious'], true) ? $this->componentSpacing : 'comfortable',
            'corners' => \in_array($this->componentCorners, ['square', 'soft', 'rounded'], true) ? $this->componentCorners : 'soft',
        ];
    }
}
