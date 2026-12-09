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

namespace Solspace\Freeform\Records\Form;

use CraftCms\Cms\Site\Data\Site;
use CraftCms\Cms\Support\Facades\Sites;
use Solspace\Freeform\Library\Persistence\Record;
use Solspace\Freeform\Models\Eloquent\FormSiteRepository;
use Solspace\Freeform\Records\FormRecord;

/**
 * @property int       $id
 * @property int       $formId
 * @property int       $siteId
 * @property \DateTime $dateCreated
 * @property \DateTime $dateUpdated
 * @property string    $uid
 */
class FormSiteRecord extends Record
{
    public const TABLE = 'freeform_forms_sites';

    public static function tableName(): string
    {
        return self::TABLE;
    }

    public static function updateSitesForForm(int $formId, array $siteIds): void
    {
        if (FormSiteRepository::isAvailable()) {
            $repository = new FormSiteRepository();
            $repository->deleteWhereFormAndSiteNotIn($formId, $siteIds);
            $existingSiteIds = $repository->siteIdsForForm($formId);
            foreach (array_diff($siteIds, $existingSiteIds) as $newId) {
                $repository->createForFormSite($formId, (int) $newId);
            }
        } else {
            $deletable = self::find()
                ->where(['formId' => $formId])
                ->andWhere(['not', ['siteId' => $siteIds]])
                ->all()
            ;

            foreach ($deletable as $record) {
                $record->delete();
            }

            $existingSiteIds = self::find()
                ->select('siteId')
                ->where(['formId' => $formId])
                ->column()
            ;

            $newIds = array_diff($siteIds, $existingSiteIds);

            foreach ($newIds as $newId) {
                $record = new self();
                $record->formId = $formId;
                $record->siteId = $newId;
                $record->save();
            }
        }

        $form = FormRecord::findOne(['id' => $formId]);

        if (!$form) {
            return;
        }

        $metadata = json_decode($form->metadata);

        if (
            $metadata
            && isset($metadata->general)
        ) {
            $metadata->general->sites = array_map('strval', $siteIds);

            $form->metadata = json_encode($metadata);
            $form->save();
        }
    }

    public function getSite(): ?Site
    {
        return Sites::getSiteById($this->siteId);
    }

    public function rules(): array
    {
        return [
            [['formId', 'siteId'], 'required'],
        ];
    }
}
