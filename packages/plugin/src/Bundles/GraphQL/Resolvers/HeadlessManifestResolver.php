<?php

namespace Solspace\Freeform\Bundles\GraphQL\Resolvers;

use CraftCms\Cms\Gql\Resolvers\Resolver;
use GraphQL\Error\Error;
use GraphQL\Type\Definition\ResolveInfo;
use Solspace\Freeform\Bundles\GraphQL\GqlPermissions;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Services\Headless\HeadlessAccessService;
use Solspace\Freeform\Services\Headless\ManifestService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class HeadlessManifestResolver extends Resolver
{
    public static function resolve(mixed $source, array $arguments, mixed $context, ResolveInfo $resolveInfo): array
    {
        $handle = (string) ($arguments['handle'] ?? '');
        if ('' === $handle) {
            throw new Error('Form handle is required.');
        }

        $form = Freeform::getInstance()->forms->getFormByHandle($handle);
        if (!$form) {
            throw new Error(\sprintf('Form "%s" not found.', $handle));
        }

        if (!GqlPermissions::canQueryAllForms() && !GqlPermissions::canQueryForm($form->getUid())) {
            throw new Error('Unable to query Freeform forms.');
        }

        try {
            app(HeadlessAccessService::class)->requireManifestAccess($form);
        } catch (AccessDeniedHttpException|NotFoundHttpException $e) {
            throw new Error($e->getMessage());
        }

        return app(ManifestService::class)->buildPublicManifest($form);
    }
}
