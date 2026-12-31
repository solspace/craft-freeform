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

use GuzzleHttp\Exception\GuzzleException;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationClientProvider;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\Single\FormMonitor\FormMonitor;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwardingUrlPolicy;
use Solspace\Freeform\Library\Exceptions\Integrations\IntegrationException;
use Solspace\Freeform\Library\Persistence\Record;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * @property int       $id
 * @property int       $integrationId
 * @property int       $formId
 * @property bool      $enabled
 * @property string    $metadata
 * @property \DateTime $dateCreated
 * @property \DateTime $dateUpdated
 * @property string    $uid
 */
class FormIntegrationRecord extends Record
{
    public const TABLE = '{{%freeform_forms_integrations}}';

    public static function tableName(): string
    {
        return self::TABLE;
    }

    /**
     * FormMonitor max-forms check — was Yii Event::on Model::EVENT_BEFORE_VALIDATE.
     */
    public function beforeValidate(): bool
    {
        if (!parent::beforeValidate()) {
            return false;
        }

        if (!PostForwardingUrlPolicy::allowsFormSave($this)) {
            $this->addError('url', Freeform::t(PostForwardingUrlPolicy::EDIT_DENIED));

            return true;
        }

        if (!$this->enabled || !$this->integrationId) {
            return true;
        }

        try {
            $integration = Freeform::getInstance()
                ->integrations
                ->getIntegrationObjectById((int) $this->integrationId)
            ;
        } catch (\Throwable) {
            return true;
        }

        if (!$integration instanceof FormMonitor) {
            return true;
        }

        $count = $this->enabledFormMonitorCount((int) $this->integrationId, $this->id ? (int) $this->id : null);

        try {
            $client = app(IntegrationClientProvider::class)->getAuthorizedClient($integration);
            $response = $client->get($integration->getApiRootUrl().'/me');
            $data = json_decode((string) $response->getBody(), true);

            if (isset($data['maxForms']) && $count >= $data['maxForms']) {
                $this->addError('enabled', 'You have reached the maximum number of ('.$data['maxForms'].') forms that can be monitored.');
                $this->enabled = false;
            }
        } catch (BadRequestHttpException|GuzzleException|IntegrationException) {
            // If we can't check the limit, don't block the save.
        }

        return true;
    }

    public function rules(): array
    {
        return [
            [['formId', 'integrationId'], 'unique', 'targetAttribute' => ['formId', 'integrationId']],
            [['formId', 'integrationId'], 'required'],
        ];
    }

    public function safeAttributes(): array
    {
        return [
            'formId',
            'integrationId',
            'enabled',
            'metadata',
        ];
    }

    private function enabledFormMonitorCount(int $integrationId, ?int $currentRecordId = null): int
    {
        $query = self::find()
            ->where([
                'integrationId' => $integrationId,
                'enabled' => true,
            ])
        ;

        if ($currentRecordId) {
            $query->andWhere(['not', ['id' => $currentRecordId]]);
        }

        return (int) $query->count();
    }
}
