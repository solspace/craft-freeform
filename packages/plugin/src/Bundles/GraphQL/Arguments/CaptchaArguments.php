<?php

namespace Solspace\Freeform\Bundles\GraphQL\Arguments;

use CraftCms\Cms\Gql\Arguments\Arguments;
use GraphQL\Type\Definition\Type;

class CaptchaArguments extends Arguments
{
    public static function getArguments(): array
    {
        return [
            'provider' => [
                'name' => 'provider',
                'type' => Type::string(),
                'description' => 'The CAPTCHA provider.',
            ],
            'siteKey' => [
                'name' => 'siteKey',
                'type' => Type::string(),
                'description' => 'The public key used by the CAPTCHA provider.',
            ],
            'question' => [
                'name' => 'question',
                'type' => Type::string(),
                'description' => 'The prompt shown by the Question CAPTCHA.',
            ],
            'challenge' => [
                'name' => 'challenge',
                'type' => Type::string(),
                'description' => 'The signed token for the displayed Question CAPTCHA prompt.',
            ],
            'verificationMode' => [
                'name' => 'verificationMode',
                'type' => Type::string(),
                'description' => 'reCAPTCHA verification API: legacy or enterprise',
            ],
            'frontendMode' => [
                'name' => 'frontendMode',
                'type' => Type::string(),
                'description' => 'reCAPTCHA frontend: managed by Freeform or external JavaScript',
            ],
            'scriptDomain' => [
                'name' => 'scriptDomain',
                'type' => Type::string(),
                'description' => 'reCAPTCHA script domain: google.com or recaptcha.net',
            ],
            'version' => [
                'name' => 'version',
                'type' => Type::string(),
                'description' => 'The Captcha version',
            ],
            'triggerOnInteract' => [
                'name' => 'triggerOnInteract',
                'type' => Type::boolean(),
                'description' => 'Will the Captcha trigger on interaction',
            ],
            'failureBehavior' => [
                'name' => 'failureBehavior',
                'type' => Type::string(),
                'description' => 'The Captcha failure behavior',
            ],
            'errorMessage' => [
                'name' => 'errorMessage',
                'type' => Type::string(),
                'description' => 'The Captcha custom error message',
            ],
            'theme' => [
                'name' => 'theme',
                'type' => Type::string(),
                'description' => 'The Captcha theme',
            ],
            'size' => [
                'name' => 'size',
                'type' => Type::string(),
                'description' => 'The Captcha size',
            ],
            'scoreThreshold' => [
                'name' => 'scoreThreshold',
                'type' => Type::string(),
                'description' => 'The Captcha score threshold',
            ],
            'action' => [
                'name' => 'action',
                'type' => Type::string(),
                'description' => 'The Captcha action',
            ],
            'locale' => [
                'name' => 'locale',
                'type' => Type::string(),
                'description' => 'The Captcha locale',
            ],
            'name' => [
                'name' => 'name',
                'type' => Type::string(),
                'description' => 'The Captcha field input name (e.g. "g-recaptcha-response", "h-captcha-response", "cf-turnstile-response", or "frc-captcha-response")',
            ],
            'startMode' => [
                'name' => 'startMode',
                'type' => Type::string(),
                'description' => 'Friendly Captcha start mode: auto, focus, or none',
            ],
            'apiEndpoint' => [
                'name' => 'apiEndpoint',
                'type' => Type::string(),
                'description' => 'Provider API endpoint or region (e.g. global for Friendly Captcha)',
            ],

            /*
             * @deprecated - this argument is no longer used
             *
             * @remove - Freeform 6.0
             */
            'handle' => [
                'name' => 'handle',
                'type' => Type::string(),
                'description' => 'The Captcha field input name (e.g. "g-recaptcha-response", "h-captcha-response", "cf-turnstile-response", or "frc-captcha-response"). Deprecated. Will be removed in Freeform 6.0.',
            ],

            /*
             * @deprecated - this argument is no longer used
             *
             * @remove - Freeform 6.0
             */
            'enabled' => [
                'name' => 'enabled',
                'type' => Type::boolean(),
                'description' => 'The Captcha state. Deprecated. Will be removed in Freeform 6.0.',
            ],
        ];
    }
}
