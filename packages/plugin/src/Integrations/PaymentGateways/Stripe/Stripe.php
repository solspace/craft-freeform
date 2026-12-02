<?php

namespace Solspace\Freeform\Integrations\PaymentGateways\Stripe;

use GuzzleHttp\Client;
use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Attributes\Property\Edition;
use Solspace\Freeform\Attributes\Property\Flag;
use Solspace\Freeform\Attributes\Property\Implementations\FieldMapping\FieldMapItem;
use Solspace\Freeform\Attributes\Property\Implementations\FieldMapping\FieldMapping;
use Solspace\Freeform\Attributes\Property\Input;
use Solspace\Freeform\Attributes\Property\Input\Special\Properties\FieldMappingTransformer;
use Solspace\Freeform\Attributes\Property\Validators;
use Solspace\Freeform\Attributes\Property\ValueGenerator;
use Solspace\Freeform\Attributes\Property\ValueTransformer;
use Solspace\Freeform\Attributes\Property\VisibilityFilter;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\PaymentGateways\Events\AfterUpdateMetadataEvent;
use Solspace\Freeform\Integrations\PaymentGateways\Events\BeforeUpdateMetadataEvent;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Properties\WebhookUrlGenerator;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Exceptions\Integrations\IntegrationException;
use Solspace\Freeform\Library\Integrations\DataObjects\FieldObject;
use Solspace\Freeform\Library\Integrations\Types\PaymentGateways\PaymentGatewayIntegration;
use Stripe as StripeAPI;
use Stripe\StripeClient;

#[Edition(Edition::PRO)]
#[Type(
    name: 'Stripe',
    type: Type::TYPE_PAYMENT_GATEWAYS,
    readme: __DIR__.'/README.md',
    iconPath: __DIR__.'/icon.svg',
)]
class Stripe extends PaymentGatewayIntegration
{
    public const LOG_CATEGORY = 'Stripe';

    /**
     * @deprecated 6.0.0 Listen for {@see BeforeUpdateMetadataEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_UPDATE_PAYMENT_METADATA = 'update-payment-metadata';

    /**
     * @deprecated 6.0.0 Listen for {@see AfterUpdateMetadataEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_AFTER_UPDATE_PAYMENT_METADATA = 'after-update-payment-metadata';

    public const CATEGORY_CUSTOMER = 'customer';
    public const CATEGORY_ADDRESS = 'address';

    #[Flag(self::FLAG_ENCRYPTED)]
    #[Flag(self::FLAG_GLOBAL_PROPERTY)]
    #[Flag(self::FLAG_ENV_SUGGEST)]
    #[Validators\Required]
    #[Input\Text(
        label: 'Publishable Key',
        instructions: 'Copy the publishable key from Stripe. Use the same account and mode as the secret key.',
        placeholder: 'pk_…',
        order: 10,
    )]
    protected string $publicKey = '';

    #[Flag(self::FLAG_ENCRYPTED)]
    #[Flag(self::FLAG_GLOBAL_PROPERTY)]
    #[Flag(self::FLAG_ENV_SUGGEST)]
    #[Validators\Required]
    #[Input\Text(
        label: 'Secret Key',
        instructions: 'Copy the matching secret key from Stripe. This stays on your server.',
        order: 20,
    )]
    protected string $secretKey = '';

    #[VisibilityFilter('Boolean(enabled)')]
    #[Input\Boolean(
        label: 'Advanced settings',
        instructions: 'Payment methods, receipts, and failed-payment actions.',
        order: 90,
    )]
    protected bool $showAdvanced = false;

    #[VisibilityFilter('Boolean(values.showAdvanced)')]
    #[VisibilityFilter('Boolean(enabled)')]
    #[Input\Text(
        label: 'One-time Payment Configuration',
        instructions: 'Optional Stripe payment method configuration ID for one-time payments. Leave blank to use your Stripe defaults.',
        placeholder: 'pmc_…',
        order: 100,
    )]
    protected string $paymentConfigurationId = '';

    #[VisibilityFilter('Boolean(values.showAdvanced)')]
    #[VisibilityFilter('Boolean(enabled)')]
    #[Input\Text(
        label: 'Subscription Payment Methods',
        instructions: 'Optional comma-separated payment method types for subscriptions. Leave blank to use your Stripe defaults.',
        placeholder: 'card, us_bank_account',
        order: 110,
    )]
    protected string $subscriptionPaymentMethods = '';

    #[Flag(self::FLAG_ENCRYPTED)]
    #[Flag(self::FLAG_GLOBAL_PROPERTY)]
    #[Flag(self::FLAG_ENV_SUGGEST)]
    #[Input\Text(
        label: 'Webhook Signing Secret',
        instructions: 'Copy the signing secret for your Stripe webhook endpoint. This is different from your API secret key.',
        placeholder: 'whsec_…',
        order: 40,
    )]
    protected string $webhookSecret = '';

    #[VisibilityFilter('Boolean(values.showAdvanced)')]
    #[VisibilityFilter('Boolean(enabled)')]
    #[Input\BooleanEnv(
        label: 'Skip Actions When Payment Fails',
        instructions: 'Keep the submission, but skip Freeform email notifications and other integrations when payment is unsuccessful.',
        order: 120,
    )]
    protected string $suppressOnFail = 'false';

    #[VisibilityFilter('Boolean(values.showAdvanced)')]
    #[VisibilityFilter('Boolean(enabled)')]
    #[Input\BooleanEnv(
        label: 'Send Stripe Receipts',
        instructions: 'Ask Stripe to email a receipt to the mapped customer email address after a successful payment. Separate from Freeform notifications.',
        order: 130,
    )]
    protected string $sendSuccessMail = 'false';

    #[Flag(self::FLAG_INSTANCE_ONLY)]
    #[VisibilityFilter('Boolean(enabled)')]
    #[ValueTransformer(FieldMappingTransformer::class)]
    #[Input\Special\Properties\FieldMapping(
        label: 'Customer Mapping',
        instructions: 'Map your form fields to Stripe Customer fields.',
        source: 'api/stripe/fields/'.self::CATEGORY_CUSTOMER,
        parameterFields: ['id' => 'id'],
    )]
    protected ?FieldMapping $customerMapping = null;

    #[Flag(self::FLAG_INSTANCE_ONLY)]
    #[VisibilityFilter('Boolean(enabled)')]
    #[ValueTransformer(FieldMappingTransformer::class)]
    #[Input\Special\Properties\FieldMapping(
        label: 'Customer Address Mapping',
        instructions: 'Map your form fields to Stripe Customer Address fields.',
        source: 'api/stripe/fields/'.self::CATEGORY_ADDRESS,
        parameterFields: ['id' => 'id'],
    )]
    protected ?FieldMapping $addressMapping = null;

    #[Flag(self::FLAG_GLOBAL_PROPERTY)]
    #[Flag(self::FLAG_READONLY)]
    #[ValueGenerator(WebhookUrlGenerator::class)]
    #[Input\Text(
        label: 'Webhook URL',
        instructions: 'Copy this into the endpoint URL when creating your Stripe webhook.',
        order: 30,
    )]
    protected string $webhookUrl = '';

    public function getPublicKey(): ?string
    {
        return $this->getProcessedValue($this->publicKey);
    }

    public function getSecretKey(): ?string
    {
        return $this->getProcessedValue($this->secretKey);
    }

    public function getPaymentConfigurationId(): ?string
    {
        return $this->getProcessedValue($this->paymentConfigurationId) ?: null;
    }

    public function getSubscriptionPaymentMethodTypes(): array
    {
        $value = $this->getProcessedValue($this->subscriptionPaymentMethods);

        return array_values(array_filter(array_map('trim', explode(',', (string) $value))));
    }

    public function getWebhookSecret(): ?string
    {
        return $this->getProcessedValue($this->webhookSecret);
    }

    public function isSuppressOnFail(): bool
    {
        return $this->getProcessedBoolean($this->suppressOnFail);
    }

    public function isSendSuccessMail(): bool
    {
        return $this->getProcessedBoolean($this->sendSuccessMail);
    }

    public function checkConnection(Client $client): bool
    {
        $charges = $this->getStripeClient()->charges->all(['limit' => 1]);

        return $charges instanceof StripeAPI\Collection;
    }

    /**
     * @return array<array{source: string, target: string}>
     */
    public function getMappedFieldHandles(Form $form): array
    {
        $map = [];

        $items = array_merge(
            $this->customerMapping?->getMapping() ?? [],
            $this->addressMapping?->getMapping() ?? [],
        );

        foreach ($items as $item) {
            // Component and Twig mappings require recomputing from the complete form.
            if (FieldMapItem::TYPE_RELATION === $item->getType() && null !== $item->getComponent()) {
                $map[] = ['source' => $item->getSource()];

                continue;
            }

            $field = $item->getField($form);

            $map[] = match ($item->getType()) {
                FieldMapItem::TYPE_RELATION => [
                    'source' => $item->getSource(),
                    'target' => $field?->getHandle(),
                ],
                default => [
                    'source' => $item->getSource(),
                ],
            };
        }

        return $map;
    }

    public function getMappedFieldValues(Form $form): array
    {
        $customerFields = $this->processMapping($form, $this->customerMapping, self::CATEGORY_CUSTOMER);
        $addressFields = $this->processMapping($form, $this->addressMapping, self::CATEGORY_ADDRESS);

        if (!empty($addressFields)) {
            $customerFields['address'] = $addressFields;
        }

        return $customerFields;
    }

    public function fetchFields(string $category): array
    {
        return match ($category) {
            self::CATEGORY_CUSTOMER => [
                new FieldObject('name', 'Full Name', FieldObject::TYPE_STRING, $category),
                new FieldObject('email', 'Email', FieldObject::TYPE_STRING, $category, true),
                new FieldObject('phone', 'Phone', FieldObject::TYPE_STRING, $category),
            ],
            self::CATEGORY_ADDRESS => [
                new FieldObject('line1', 'Address #1', FieldObject::TYPE_STRING, $category),
                new FieldObject('line2', 'Address #2', FieldObject::TYPE_STRING, $category),
                new FieldObject('city', 'City', FieldObject::TYPE_STRING, $category),
                new FieldObject('state', 'State', FieldObject::TYPE_STRING, $category),
                new FieldObject('postal_code', 'Zip', FieldObject::TYPE_STRING, $category),
                new FieldObject('country', 'Country', FieldObject::TYPE_STRING, $category),
            ],
            default => [],
        };
    }

    public function getStripeClient(): StripeClient
    {
        static $clients = [];
        if (!isset($clients[$this->getId()])) {
            $secretKey = $this->getSecretKey();
            if (empty($secretKey)) {
                throw new IntegrationException('Stripe secret key is not set correctly.');
            }

            $clients[$this->getId()] = new StripeClient($secretKey);

            StripeAPI\Stripe::setAppInfo(
                'solspace/craft-freeform',
                Freeform::getInstance()->getVersion(),
                'https://docs.solspace.com/craft/freeform'
            );
        }

        return $clients[$this->getId()];
    }

    public function getApiRootUrl(): string
    {
        return 'https://api.stripe.com/';
    }

    protected function getProcessableFields(string $category): array
    {
        $indexed = [];
        foreach ($this->fetchFields($category) as $field) {
            $indexed[$field->getHandle()] = $field;
        }

        return $indexed;
    }
}
