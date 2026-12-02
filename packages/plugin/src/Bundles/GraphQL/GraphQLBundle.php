<?php

namespace Solspace\Freeform\Bundles\GraphQL;

use CraftCms\Cms\Gql\Events\GqlSchemaComponentsResolving;
use CraftCms\Cms\Gql\GqlMutations;
use CraftCms\Cms\Gql\GqlQueries;
use CraftCms\Cms\Gql\GqlTypes;
use CraftCms\Cms\Support\Facades\Gql as GqlFacade;
use Illuminate\Support\Facades\Event as SoftEvent;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\AttributeInterface;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\AttributesInterface;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\ButtonsAttributesInterface;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\ButtonsInterface;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\CaptchaInterface;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\CsrfTokenInterface;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\DynamicNotificationInterface;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\FieldInterface;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\FieldRuleInterface;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\FormInterface;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\FormPropertiesInterface;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\FreeformInterface;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\GoogleTagManagerInterface;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\HoneypotInterface;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\JavascriptTestInterface;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\NotificationTemplateInterface;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\OpinionScaleInterface;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\OptionInterface;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\PageInterface;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\PageRuleInterface;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\PostForwardingInterface;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\RowInterface;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\RuleConditionInterface;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\RulesInterface;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\SubmissionInterface;
use Solspace\Freeform\Bundles\GraphQL\Interfaces\UrlParameterTrackingInterface;
use Solspace\Freeform\Bundles\GraphQL\Mutations\HeadlessSubmitMutation;
use Solspace\Freeform\Bundles\GraphQL\Mutations\SubmissionMutation;
use Solspace\Freeform\Bundles\GraphQL\Queries\FreeformQuery;
use Solspace\Freeform\Bundles\GraphQL\Queries\HeadlessManifestQuery;
use Solspace\Freeform\Events\Forms\CreatePersistFormEvent;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Events\Forms\UpsertPersistFormEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * GraphQL registration: {@see GqlTypes} / {@see GqlQueries} / {@see GqlMutations}
 * + {@see GqlSchemaComponentsResolving}.
 */
class GraphQLBundle extends FeatureBundle
{
    public function __construct()
    {
        // Skip DB work on CP GraphQL explorer
        if (request()->isCpRequest()) {
            $path = '/'.ltrim((string) request()->path(), '/');
            if (preg_match('#(^|/)graphiql(/|$)#', $path)) {
                return;
            }
        }

        if ($this->plugin()->edition()->isBelow(Freeform::EDITION_LITE)) {
            return;
        }

        $freeform = Freeform::getInstance();
        if ($freeform->settings->isAllowDashesInFieldHandles()) {
            return;
        }

        app(GqlTypes::class)->register(
            FreeformInterface::class,
            FormInterface::class,
            FieldInterface::class,
            PageInterface::class,
            RowInterface::class,
            OptionInterface::class,
            OpinionScaleInterface::class,
            HoneypotInterface::class,
            CsrfTokenInterface::class,
            CaptchaInterface::class,
            AttributeInterface::class,
            AttributesInterface::class,
            SubmissionInterface::class,
            ButtonsInterface::class,
            ButtonsAttributesInterface::class,
            NotificationTemplateInterface::class,
            RuleConditionInterface::class,
            PageRuleInterface::class,
            FieldRuleInterface::class,
            RulesInterface::class,
            FormPropertiesInterface::class,
            DynamicNotificationInterface::class,
            PostForwardingInterface::class,
            GoogleTagManagerInterface::class,
            JavascriptTestInterface::class,
            UrlParameterTrackingInterface::class,
        );

        app(GqlQueries::class)->register(
            FreeformQuery::class,
            HeadlessManifestQuery::class,
        );

        app(GqlMutations::class)->register(
            SubmissionMutation::class,
            HeadlessSubmitMutation::class,
        );

        SoftEvent::listen(
            static function (GqlSchemaComponentsResolving $event) use ($freeform) {
                $group = $freeform->name;
                $forms = $freeform->forms->getAllForms();

                $formsCategory = GqlPermissions::CATEGORY_FORMS;
                $submissionsCategory = GqlPermissions::CATEGORY_SUBMISSIONS;

                $queries = [];
                $queries[$formsCategory.'.all:read'] = [
                    'label' => Freeform::t('View all forms'),
                ];

                $mutations = [];
                $mutations[$submissionsCategory.'.all:create'] = [
                    'label' => Freeform::t('Create submissions for all forms'),
                ];

                foreach ($forms as $form) {
                    $formUid = $form->getUid();
                    $formName = $form->getName();

                    $formsScopeByContext = $formsCategory.'.'.$formUid;

                    $queries[$formsScopeByContext.':read'] = [
                        'label' => Freeform::t('View "{formName}" form', [
                            'formName' => $formName,
                        ]),
                    ];

                    $submissionsScopeByContext = $submissionsCategory.'.'.$formUid;

                    $mutations[$submissionsScopeByContext.':create'] = [
                        'label' => Freeform::t('Create submissions for form "{formName}"', [
                            'formName' => $formName,
                        ]),
                    ];
                }

                $event->queries[$group] = $queries;

                $event->mutations[$group] = $mutations;
            }
        );

        app(FreeformDispatcher::class)->listen(
            CreatePersistFormEvent::class,
            function (PersistFormEvent $event) {
                if (!$event->hasErrors()) {
                    $this->flushCaches();
                }
            }
        );

        app(FreeformDispatcher::class)->listen(
            UpsertPersistFormEvent::class,
            function (PersistFormEvent $event) {
                if (!$event->hasErrors()) {
                    $this->flushCaches();
                }
            }
        );
    }

    private function flushCaches(): void
    {
        GqlFacade::flushCaches();
    }
}
