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

namespace Solspace\Freeform\Integrations\EmailMarketing\Campaign;

use CraftCms\Cms\Field\Checkboxes;
use CraftCms\Cms\Field\Color;
use CraftCms\Cms\Field\Date;
use CraftCms\Cms\Field\Dropdown;
use CraftCms\Cms\Field\Email;
use CraftCms\Cms\Field\Entries;
use CraftCms\Cms\Field\Lightswitch;
use CraftCms\Cms\Field\MultiSelect;
use CraftCms\Cms\Field\Number;
use CraftCms\Cms\Field\PlainText;
use CraftCms\Cms\Field\RadioButtons;
use CraftCms\Cms\Field\Tags;
use CraftCms\Cms\Field\Url;
use CraftCms\Cms\Field\Users;
use CraftCms\Cms\Support\Facades\Fields;
use CraftCms\Cms\Support\Facades\Plugins;
use GuzzleHttp\Client;
use putyourlightson\campaign\elements\ContactElement;
use putyourlightson\campaign\elements\MailingListElement;
use Solspace\Freeform\Library\Integrations\DataObjects\FieldObject;
use Solspace\Freeform\Library\Integrations\Types\EmailMarketing\DataObjects\ListObject;
use Solspace\Freeform\Library\Integrations\Types\EmailMarketing\EmailMarketingIntegration;

abstract class BaseCampaignIntegration extends EmailMarketingIntegration implements CampaignIntegrationInterface
{
    protected const LOG_CATEGORY = 'Campaign';

    protected const CATEGORY_CUSTOM = 'Custom';

    public function checkConnection(Client $client): bool
    {
        return self::isInstallable();
    }

    public static function isInstallable(): bool
    {
        return Plugins::isPluginInstalled('campaign');
    }

    public function fetchFields(ListObject $list, string $category, Client $client): array
    {
        $fieldTypeMap = [
            Checkboxes::class => FieldObject::TYPE_ARRAY,
            Color::class => FieldObject::TYPE_STRING,
            Date::class => FieldObject::TYPE_STRING,
            Dropdown::class => FieldObject::TYPE_STRING,
            Email::class => FieldObject::TYPE_STRING,
            Lightswitch::class => FieldObject::TYPE_BOOLEAN,
            Entries::class => FieldObject::TYPE_ARRAY,
            MultiSelect::class => FieldObject::TYPE_ARRAY,
            Number::class => FieldObject::TYPE_NUMERIC,
            PlainText::class => FieldObject::TYPE_STRING,
            RadioButtons::class => FieldObject::TYPE_STRING,
            Tags::class => FieldObject::TYPE_ARRAY,
            Url::class => FieldObject::TYPE_ARRAY,
            Users::class => FieldObject::TYPE_ARRAY,
        ];

        $fieldList = [];

        $fieldLayout = Fields::getLayoutByType(ContactElement::class);

        foreach ($fieldLayout->getCustomFields() as $field) {
            $fieldClass = $field::class;

            if (!\in_array($fieldClass, array_keys($fieldTypeMap), true)) {
                continue;
            }

            $fieldList[] = new FieldObject(
                $field->handle,
                $field->name,
                $fieldTypeMap[$fieldClass],
                $category,
                $field->required,
            );
        }

        return $fieldList;
    }

    public function fetchLists(Client $client): array
    {
        $orderBy = ['elements_sites.slug' => 'ASC'];

        $orderBy['elements_sites.title'] = 'ASC';

        $mailingLists = MailingListElement::find()
            ->site('*')
            ->orderBy($orderBy)
            ->all()
        ;

        $lists = [];

        foreach ($mailingLists as $list) {
            $lists[] = new ListObject(
                $list->id,
                $list->title.' ('.$list->site.')',
                $list->subscribedCount,
            );
        }

        return $lists;
    }
}
