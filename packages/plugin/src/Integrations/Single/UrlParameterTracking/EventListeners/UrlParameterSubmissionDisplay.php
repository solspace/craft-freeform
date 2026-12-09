<?php

namespace Solspace\Freeform\Integrations\Single\UrlParameterTracking\EventListeners;

use CraftCms\Cms\Support\Facades\TemplateHooks;
use CraftCms\Cms\View\TemplateMode;
use CraftCms\Cms\View\TemplateRoots;
use Solspace\Freeform\Integrations\Single\UrlParameterTracking\Records\UrlTrackingParameterRecord;
use Solspace\Freeform\Library\Bundles\FeatureBundle;

use function CraftCms\Cms\template;

class UrlParameterSubmissionDisplay extends FeatureBundle
{
    public function __construct()
    {
        app(TemplateRoots::class)->register(
            TemplateMode::Cp,
            'freeform-url-parameters',
            __DIR__.'/../Templates',
        );

        TemplateHooks::register(
            'freeform.submissions.edit.sidepanel',
            [$this, 'renderSidepanel']
        );
    }

    public function renderSidepanel(array &$context): ?string
    {
        $submission = $context['submission'];

        $trackingParameters = UrlTrackingParameterRecord::getForSubmission($submission)
            ->asArray()
            ->all()
        ;

        if (!$trackingParameters) {
            return null;
        }

        return template(
            'freeform-url-parameters/url-parameters-side-panel',
            ['trackingParameters' => $trackingParameters],
        );
    }
}
