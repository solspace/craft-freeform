<?php

namespace Solspace\Freeform\Bundles\Backup\Export;

use Illuminate\Support\Facades\Cache;
use Solspace\Freeform\Bundles\Backup\DTO\FreeformDataset;
use Solspace\Freeform\Library\Helpers\CryptoHelper;
use Solspace\Freeform\Library\ServerSentEvents\SSE;
use Solspace\Freeform\Services\FormsService;
use Symfony\Component\Serializer\Serializer;

use function CraftCms\Cms\craftAuth;

/**
 * Body of the export event stream (`freeform/api/export`), shared by the native Laravel
 * `StreamedResponse` route and the legacy Yii action. It never `exit`s — callers decide how to end the request.
 *
 * Token store is the Yii cache: reads `freeform-export-{token}` (written by the `init` endpoint) and writes
 * `freeform-export-file-{token}` (read by `download`).
 */
class ExportStreamRunner
{
    public const TOKEN_TTL = 30;

    public function __construct(
        private readonly FreeformFormsExporter $exporter,
        private readonly FormsService $forms,
        private readonly Serializer $serializer,
    ) {}

    public static function exportKey(string $token): string
    {
        return 'freeform-export-'.craftAuth()->id()."-{$token}";
    }

    public static function exportFileKey(string $token): string
    {
        return 'freeform-export-file-'.craftAuth()->id()."-{$token}";
    }

    /**
     * @param array<string, mixed> $options the payload stored by `export/forms/init`
     */
    public function run(array $options, SSE $sse): void
    {
        $password = $options['password'] ?? null;

        $this->exporter->setOptions($options);

        $formsByUid = [];
        foreach ($this->forms->getAllForms() as $form) {
            $formsByUid[$form->getUid()] = $form;
        }

        $sse->message('info', 'Collecting data');

        $collection = $this->exporter->collect();

        $this->announceTotals($sse, $collection);

        $chunks = array_filter([
            'forms.jsonl' => $collection->getForms(),
            'favorites.jsonl' => $collection->getFavorites(),
            'form-groups.jsonl' => $collection->getFormGroups(),
            'limited-users.jsonl' => $collection->getLimitedUsers(),
            'notifications.jsonl' => $collection->getTemplates()->getNotification(),
            'pdf-templates.jsonl' => $collection->getTemplates()->getPdf(),
            'wrapper-templates.jsonl' => $collection->getTemplates()->getWrapper(),
            'formatting-templates.jsonl' => $collection->getTemplates()->getFormatting(),
            'success-templates.jsonl' => $collection->getTemplates()->getSuccess(),
            'integrations.jsonl' => $collection->getIntegrations(),
            'settings.json' => $collection->getSettings(),
        ]);

        $zipPath = tempnam(sys_get_temp_dir(), 'freeform-export-');

        $zip = new \ZipArchive();
        if (true !== $zip->open($zipPath, \ZipArchive::CREATE)) {
            $sse->message('err', json_encode(['Could not create zip file']));
            $sse->message('exit', 'error');

            return;
        }

        if ($password) {
            $zip->setPassword($password);
        }

        foreach ($chunks as $name => $chunk) {
            $file = pathinfo($name, \PATHINFO_FILENAME);

            $format = pathinfo($name, \PATHINFO_EXTENSION);
            $data = $this->serializer->serialize($chunk, $format);
            if (empty($data)) {
                continue;
            }

            $zip->addFromString($name, $data);
            if ($password) {
                $zip->setEncryptionName($name, \ZipArchive::EM_AES_256);
            }

            $sse->message('info', 'Exporting '.$file);
            $sse->message('reset', 1);
            $sse->message('progress', 1);
        }

        $context = ['groups' => ['export']];

        $unlinkFiles = [];
        foreach ($collection->getFormSubmissions() as $formSubmissions) {
            $total = $formSubmissions->submissionBatchProcessor->total();
            if (!$total) {
                continue;
            }

            $uid = $formSubmissions->formUid;
            $form = $formsByUid[$uid] ?? null;
            $formName = $form ? $form->name : $uid;

            $sse->message('info', 'Exporting submissions for '.$formName);

            $tmp = tempnam(sys_get_temp_dir(), 'submissions-'.$uid);
            $unlinkFiles[] = $tmp;
            $file = fopen($tmp, 'w');

            $sse->message('reset', $total);

            foreach ($formSubmissions->submissionBatchProcessor->batch(100) as $submissions) {
                foreach ($submissions as $submission) {
                    $processed = \call_user_func($formSubmissions->getProcessor(), $submission);
                    $data = $this->serializer->encode($processed->toArray(), 'json', $context);
                    fwrite($file, $data.\PHP_EOL);
                }

                $sse->message('progress', \count($submissions));
            }

            fclose($file);

            $zip->addFile($tmp, 'submissions-'.$uid.'.jsonl');
            if ($password) {
                $zip->setEncryptionName('submissions-'.$uid.'.jsonl', \ZipArchive::EM_AES_256);
            }
        }

        $this->addTemplateFolders($zip, 'formatting', $collection->getTemplates()->getFormatting(), $collection->getTemplates()->getSuccess());
        $this->addTemplateFolders($zip, 'success', $collection->getTemplates()->getSuccess(), null);

        $zip->close();

        // The archive is written on close(); the per-form scratch files are no longer needed.
        foreach ($unlinkFiles as $file) {
            @unlink($file);
        }

        $token = CryptoHelper::getUniqueToken(14);
        Cache::put(self::exportFileKey($token), $zipPath, self::TOKEN_TTL);

        $sse->message('file-token', $token);
        $sse->message('exit', 'done');
    }

    /**
     * Single-file templates are added directly under `templates/{kind}/{fileName}`;
     * `…/index.twig|html` templates are folder templates (returns null → the whole folder is zipped).
     */
    public static function templateEntryName(string $kind, string $fileName, string $path): ?string
    {
        if (preg_match('/\/index\.(twig|html)$/', $fileName)) {
            return null;
        }

        return 'templates/'.$kind.'/'.$fileName;
    }

    /**
     * `templates/` is created when either template kind exists; each kind then gets its own folder.
     * Called once per kind: `$companion` (the other kind) only influences the parent-folder creation.
     */
    private function addTemplateFolders(\ZipArchive $zip, string $kind, object $templates, ?object $companion): void
    {
        if (null !== $companion && ($templates->count() || $companion->count())) {
            $zip->addEmptyDir('templates');
        }

        if ($templates->count() <= 0) {
            return;
        }

        $zip->addEmptyDir('templates/'.$kind);

        foreach ($templates as $template) {
            $localName = self::templateEntryName($kind, $template->fileName, $template->path);
            if (null !== $localName) {
                $zip->addFile($template->path, $localName);

                continue;
            }

            $folderPath = \dirname($template->path);
            $this->addFolderToZip($zip, $folderPath, 'templates/'.$kind.'/'.basename($folderPath));
        }
    }

    private function announceTotals(SSE $sse, FreeformDataset $dataset): void
    {
        $templates = $dataset->getTemplates();
        $forms = $dataset->getForms();
        $submissions = $dataset->getFormSubmissions();

        $sse->message(
            'total',
            array_sum([
                $templates->count(),
                $forms->count(),
                $submissions->getTotals(),
            ])
        );
    }

    private function addFolderToZip(\ZipArchive $zip, string $folderPath, string $prefix = ''): bool
    {
        $folderPath = rtrim($folderPath, '/\\').\DIRECTORY_SEPARATOR;
        $prefix = rtrim($prefix, '/\\').'/';

        $dir = opendir($folderPath);
        if (!$dir) {
            return false;
        }

        while (($file = readdir($dir)) !== false) {
            if ('.' == $file || '..' == $file) {
                continue;
            }

            $fullPath = $folderPath.$file;
            $localPath = $prefix.$file;

            if (is_dir($fullPath)) {
                $zip->addEmptyDir($localPath);
                $this->addFolderToZip($zip, $fullPath, $localPath);
            } else {
                $zip->addFile($fullPath, $localPath);
            }
        }

        closedir($dir);

        return true;
    }
}
