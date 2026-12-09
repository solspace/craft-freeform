<?php

namespace Solspace\Freeform\Bundles\GraphQL\Arguments\Inputs;

use CraftCms\Cms\Gql\Arguments\Arguments;
use GraphQL\Type\Definition\Type as GraphQLType;
use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Bundles\GraphQL\Types\Inputs\CaptchaInputType;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;

class CaptchaInputArguments extends Arguments
{
    private static Form $form;

    public static function setForm(Form $form): void
    {
        self::$form = $form;
    }

    public static function getArguments(): array
    {
        $integrations = Freeform::getInstance()->integrations->getForForm(self::$form, Type::TYPE_CAPTCHAS);
        if (!$integrations) {
            return [];
        }

        $enabled = array_filter($integrations, static fn ($integration) => $integration->isEnabled());
        if (!$enabled) {
            return [];
        }

        return [
            'captcha' => [
                'name' => 'captcha',
                'type' => CaptchaInputType::getType(),
                'description' => 'The Captcha field input name and value.',
            ],
            'captchas' => [
                'name' => 'captchas',
                'type' => GraphQLType::listOf(GraphQLType::nonNull(CaptchaInputType::getType())),
                'description' => 'Named CAPTCHA responses for forms that use multiple providers.',
            ],
        ];
    }
}
