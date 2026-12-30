<?php

namespace Solspace\Freeform\Elements\Actions;

use CraftCms\Cms\Element\Actions\ElementAction;
use CraftCms\Cms\Element\Queries\Contracts\ElementQueryInterface;
use CraftCms\Cms\Support\Facades\HtmlStack;
use Solspace\Freeform\Bundles\Export\Collections\FieldDescriptorCollection;
use Solspace\Freeform\Bundles\Export\Implementations\Csv\ExportCsv;
use Solspace\Freeform\Bundles\Export\Objects\FieldDescriptor;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Exceptions\FreeformException;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Resources\SoftAssetRegistrar;
use Solspace\Freeform\Library\Resources\SubmissionIndexLegacyAsset;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class ExportCSVAction extends ElementAction
{
    public function getTriggerLabel(): string
    {
        return Freeform::t('Export to CSV');
    }

    public function getTriggerHtml(): ?string
    {
        $type = json_encode(static::class);
        SoftAssetRegistrar::register(SubmissionIndexLegacyAsset::class);
        // CP loads all locale translations via window.Craft.translations (registerTranslations no-op).

        $js = <<<EOT
            (function()
            {
            	var trigger = new Craft.ElementActionTrigger({
            		handle: 'Freeform_ExportCSV',
            		batch: true,
            		type: {$type},
            		activate: function(\$selectedItems)
            		{
            		    var ids = [];
            		    \$selectedItems.each(function() {
            		        ids.push($(this).data("id"));
            		    });

                        window.freeform_export_csv(ids);
            		}
            	});
            })();
            EOT;

        HtmlStack::js($js);

        return null;
    }

    public function performAction(ElementQueryInterface $query): bool
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_ACCESS_QUICK_EXPORT);

        $exportProfilesService = Freeform::getInstance()->exportProfiles;

        try {
            $submission = $exportProfilesService->getSubmissionForExport($query);
        } catch (BadRequestHttpException|FreeformException $exception) {
            $this->setMessage($exception->getMessage());

            return false;
        }

        $descriptors = new FieldDescriptorCollection();

        $form = $submission->getForm();
        $exportProfilesService->requireReadableForm($form?->getId(), currentSite: true);
        foreach ($submission as $key => $value) {
            if (!$value instanceof FieldInterface) {
                $descriptors->add(new FieldDescriptor($key, ucfirst($key)));
            }
        }

        foreach ($form->getLayout()->getFields()->getStorableFields() as $field) {
            $descriptors->add(new FieldDescriptor($field->getId(), $field->getLabel()));
        }

        $exporter = new ExportCsv(
            $form,
            $query,
            $descriptors,
            $exportProfilesService->getExportSettings(),
        );

        $fileName = \sprintf('%s submissions %s.csv', $form->name, date('Y-m-d H:i'));

        Freeform::getInstance()->exportProfiles->outputFile($exporter->export(), $fileName, $exporter->getMimeType());

        return true;
    }
}
