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

namespace Solspace\Freeform\Library\Integrations;

use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Events\Integrations\BuildMappingContextEvent;
use Solspace\Freeform\Events\Integrations\FailedRequestEvent;
use Solspace\Freeform\Events\Integrations\IntegrationResponseEvent;

interface IntegrationInterface
{
    /**
     * @deprecated 6.0.0 Listen for {@see IntegrationResponseEvent} via FreeformDispatcher
     */
    public const EVENT_AFTER_RESPONSE = 'after-response';

    /**
     * @deprecated 6.0.0 Listen for {@see FailedRequestEvent} via FreeformDispatcher
     */
    public const EVENT_ON_FAILED_REQUEST = 'on-failed-request';

    /**
     * @deprecated 6.0.0 Listen for {@see BuildMappingContextEvent} via FreeformDispatcher
     */
    public const EVENT_BUILD_MAPPING_CONTEXT = 'build-mapping-context';

    public const FLAG_GLOBAL_PROPERTY = 'global-property';
    public const FLAG_AS_HIDDEN_IN_INSTANCE = 'as-hidden-in-instance';
    public const FLAG_AS_READONLY_IN_INSTANCE = 'as-readonly-in-instance';
    public const FLAG_INSTANCE_ONLY = 'instance';
    public const FLAG_INTERNAL = 'internal';
    public const FLAG_ENCRYPTED = 'encrypted';
    public const FLAG_READONLY = 'readonly';
    public const FLAG_ENV_SUGGEST = 'env-suggest';

    public function getId(): ?int;

    public function getUid(): ?string;

    public function getInstanceId(): ?int;

    public function getInstanceUid(): ?string;

    public function setId(int $id): self;

    public function isEnabled(): bool;

    public function getHandle(): ?string;

    public function getName(): ?string;

    /**
     * Returns the integration service provider short name
     * i.e. - MailChimp, Constant Contact, Salesforce, etc..
     */
    public function getServiceProvider(): string;

    public function getTypeDefinition(): Type;

    public static function isInstallable(): bool;
}
