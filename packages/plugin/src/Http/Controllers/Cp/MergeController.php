<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Flash;
use CraftCms\Cms\Support\Url;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Cp\Concerns\RendersCpTemplates;
use Solspace\Freeform\Library\Forms\Merge\MergeSizeException;
use Solspace\Freeform\Library\Forms\Merge\TextRules;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Resources\SoftAssetRegistrar;
use Solspace\Freeform\Resources\Bundles\FormMergeBundle;
use Solspace\Freeform\Services\BackgroundFormMergeService;
use Solspace\Freeform\Services\FormMergeService;
use Solspace\Freeform\Services\FormTrashService;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use function CraftCms\Cms\craftAuth;

final class MergeController
{
    use ReadsRequestBody;
    use RendersCpTemplates;

    public function __invoke(Request $request): Response
    {
        $response = $this->index($request);
        if ($response instanceof CpScreenResponse) {
            $response = $response->toResponse($request);
        }
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    private function index(Request $request): CpScreenResponse|Response
    {
        if (!FormMergeService::canAccess()) {
            throw new AccessDeniedHttpException();
        }

        SoftAssetRegistrar::register(FormMergeBundle::class);
        $data = $this->body($request);
        $isPost = $request->isMethod('POST');
        $service = new FormMergeService();
        $background = new BackgroundFormMergeService($service);
        $userId = (int) craftAuth()->id();
        $jobId = $isPost
            ? ($data['mergeId'] ?? null)
            : $request->query('merge');
        if (null !== $jobId) {
            if (!\is_scalar($jobId) || !ctype_digit((string) $jobId)) {
                throw new BadRequestHttpException();
            }

            return $this->backgroundStatus($background, (int) $jobId, $userId, $isPost, $data);
        }

        $trash = new FormTrashService();
        $action = $isPost ? ($data['trashAction'] ?? null) : null;
        if (null !== $action) {
            $id = ($data['trashedForm'] ?? null);
            if (!\in_array($action, ['restore', 'purge'], true) || !\is_scalar($id) || !ctype_digit((string) $id)) {
                throw new BadRequestHttpException();
            }
            if (!$service->canDelete()) {
                throw new AccessDeniedHttpException();
            }

            try {
                $trash->change((int) $id, 'purge' === $action, mergeOnly: true);
                Flash::success(Freeform::t('purge' === $action ? 'The original form was permanently deleted.' : 'The original form was restored.'));
            } catch (\DomainException $exception) {
                Flash::error($exception->getMessage());
            }

            return $this->redirectToCp('freeform/export/merge');
        }

        $forms = $service->forms();
        $variables = [
            'forms' => $forms,
            'step' => 'choose',
            'jobs' => $background->listForUser($userId, PermissionHelper::isAdmin()),
            'trashedForms' => !$isPost && $service->canDelete() && BackgroundFormMergeService::isAvailable() ? $trash->listForms(mergeOnly: true) : [],
        ];
        if (!$isPost) {
            return $this->renderCpScreen('freeform/export/merge/index', $variables);
        }

        $step = ($data['step'] ?? null);
        if (!\in_array($step, ['map', 'review', 'back', 'apply'], true)) {
            throw new BadRequestHttpException();
        }
        $sourceId = ($data['source'] ?? null);
        $targetId = ($data['target'] ?? null);
        if (!\is_scalar($sourceId) || !\is_scalar($targetId)
            || !ctype_digit((string) $sourceId) || !ctype_digit((string) $targetId)
            || !isset($forms[$sourceId], $forms[$targetId])) {
            throw new BadRequestHttpException(Freeform::t('Select two forms you have permission to manage.'));
        }
        if ((int) $sourceId === (int) $targetId) {
            $variables['error'] = Freeform::t('Choose two different forms to merge.');
            $variables['sourceId'] = $sourceId;

            return $this->renderCpScreen('freeform/export/merge/index', $variables);
        }

        $source = $forms[$sourceId];
        $target = $forms[$targetId];
        $canMove = $service->canMove($source, $target);
        $canDelete = $canMove && $service->canDelete();
        $move = 'map' === $step ? $canMove : '1' === ($data['move'] ?? null);
        $delete = 'map' === $step ? $canDelete : '1' === ($data['delete'] ?? null);
        $restartJob = null;
        if ('map' === $step && null !== ($restartId = ($data['restartMerge'] ?? null))) {
            if (!\is_scalar($restartId) || !ctype_digit((string) $restartId)) {
                throw new BadRequestHttpException();
            }
            $restartJob = $background->forUser((int) $restartId, $userId);
            if (!$restartJob || 'stopped' !== $restartJob['status']
                || (int) $restartJob['sourceId'] !== (int) $sourceId || (int) $restartJob['targetId'] !== (int) $targetId) {
                throw new NotFoundHttpException();
            }
            if (!$canMove) {
                throw new AccessDeniedHttpException();
            }
            $delete = $canDelete && ($restartJob['state']['deleteOriginal'] ?? false);
        }
        if (($move && !$canMove) || ($delete && !$canDelete)) {
            throw new AccessDeniedHttpException();
        }

        $input = ($data['mapping'] ?? []);
        if (!\is_array($input)) {
            throw new BadRequestHttpException();
        }
        $encodedTextInput = ($data['textRules'] ?? '[]');
        $textInput = \is_string($encodedTextInput) ? json_decode($encodedTextInput, true) : null;
        if (!\is_array($textInput) || !array_is_list($textInput)) {
            throw new BadRequestHttpException(Freeform::t('The submitted text rules are invalid.'));
        }
        $directMappings = $input;

        try {
            $variables = array_merge($variables, $service->mapping($source, $target), compact('source', 'target', 'canMove', 'canDelete', 'move', 'delete', 'input', 'textInput'));
            $variables['step'] = 'map';
            if ('map' === $step) {
                foreach ($variables['rows'] as $id => $row) {
                    $variables['input'][$id] = $row['suggested'] ?? 'skip';
                }
                if (isset($restartJob['state']['restartMapping'])) {
                    try {
                        [$variables['input'], $variables['textInput']] = $service->restartMapping($variables, $restartJob['state']['restartMapping']);
                    } catch (\DomainException) {
                        $variables['error'] = Freeform::t('The previous mapping no longer fits these forms. Check the suggested mappings and set up any Split or Combine rules again.');
                    }
                }
            }
            if ('review' === $step || 'apply' === $step) {
                $directMappings = TextRules::directMappings($input, $textInput);
            }

            if ('review' === $step) {
                $variables['review'] = $service->review($source, $target, $directMappings, $move, $delete, $textInput);
                $variables['step'] = 'review';
            }
            if ('apply' === $step) {
                $token = ($data['token'] ?? null);
                if ('1' !== ($data['confirmed'] ?? null) || !\is_string($token)) {
                    throw new \DomainException(Freeform::t('Confirm that you reviewed the merge before applying it.'));
                }
                if ($move) {
                    $this->requireBackupConfirmation($data);
                }

                $result = $service->merge($source, $target, $directMappings, $move, $delete, $token, textInput: $textInput);
                Flash::success($delete && !$result['trashed']
                    ? Freeform::t('Merge complete. The original form was kept because it still has submissions.')
                    : Freeform::t('Merge complete.'));
                $request->session()->flash('freeformMergeResult', array_merge($result, [
                    'target' => $target->getName(),
                    'targetId' => $target->getId(),
                ]));

                return $this->redirectToCp('freeform/export/merge');
            }
        } catch (MergeSizeException $exception) {
            try {
                return redirect()->to($this->backgroundUrl($background->start($source, $target, $directMappings, $textInput, deleteOriginal: $delete)));
            } catch (\DomainException $backgroundError) {
                $variables['error'] = $backgroundError->getMessage();
            } catch (\Throwable $backgroundError) {
                Log::error('Freeform background merge could not start.', ['exceptionClass' => $backgroundError::class]);
                $variables['error'] = Freeform::t('The background review could not be started. Check the forms and queue before trying again.');
            }
        } catch (\DomainException $exception) {
            $variables['error'] = $exception->getMessage();
        } catch (\Throwable $exception) {
            Log::error('Freeform form merge could not be completed.', ['exceptionClass' => $exception::class]);
            $variables['error'] = Freeform::t('The merge could not be completed. Check the forms before trying again.');
        }

        return $this->renderCpScreen('freeform/export/merge/index', $variables);
    }

    private function backgroundStatus(BackgroundFormMergeService $service, int $id, int $userId, bool $isPost, array $data): CpScreenResponse|Response
    {
        $isAdmin = PermissionHelper::isAdmin();
        $job = $service->forUser($id, $userId, $isAdmin);
        if (!$job) {
            throw new NotFoundHttpException();
        }

        $error = null;
        if ($isPost) {
            try {
                switch ($data['jobAction'] ?? null) {
                    case 'apply':
                        if ('1' !== ($data['confirmed'] ?? null)) {
                            throw new \DomainException(Freeform::t('Confirm that you reviewed the field mapping before moving submissions.'));
                        }
                        $this->requireBackupConfirmation($data);
                        $service->apply($id, $userId);

                        break;

                    case 'resume':
                        $service->resume($id, $userId);

                        break;

                    case 'stop':
                        $service->stop($id, $userId, $isAdmin);

                        break;

                    default:
                        throw new BadRequestHttpException();
                }

                return redirect()->to($this->backgroundUrl($id));
            } catch (\DomainException $exception) {
                $error = $exception->getMessage();
            } catch (HttpException $exception) {
                throw $exception;
            } catch (\Throwable $exception) {
                Log::error('Freeform form merge could not be completed.', ['exceptionClass' => $exception::class]);
                $error = Freeform::t('The background merge could not be updated. Check the queue and try again.');
            }
        }

        $submissionUrls = [];
        $canStartNewMerge = false;
        if ('stopped' === $job['status'] && PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_ACCESS)) {
            $forms = Freeform::getInstance()->forms;
            $allowedIds = array_fill_keys($forms->getAllowedReadFormIds(), true);
            foreach (['source', 'target'] as $role) {
                $formId = (int) $job[$role.'Id'];
                if (isset($allowedIds[$formId]) && ($form = $forms->getFormById($formId))) {
                    $submissionUrls[$role] = Url::cpUrl('freeform/submissions/'.$form->getHandle());
                }
            }

            $merge = new FormMergeService();
            $eligibleForms = $merge->forms();
            $source = $eligibleForms[$job['sourceId']] ?? null;
            $target = $eligibleForms[$job['targetId']] ?? null;
            $canStartNewMerge = $source && $target && $merge->canMove($source, $target);
        }

        return $this->renderCpScreen('freeform/export/merge/background', array_filter([
            'job' => $job,
            'ownsJob' => (int) $job['userId'] === $userId,
            'canPreviewTextRules' => $service->canPreviewTextRules($job),
            'statusUrl' => $this->backgroundUrl($id),
            'submissionUrls' => $submissionUrls,
            'canStartNewMerge' => $canStartNewMerge,
            'error' => $error,
        ], static fn ($value) => null !== $value));
    }

    private function requireBackupConfirmation(array $data): void
    {
        if ('1' !== ($data['backupConfirmed'] ?? null)) {
            throw new \DomainException(Freeform::t('Confirm that you backed up the site database before moving submissions.'));
        }
    }

    private function backgroundUrl(int $id): string
    {
        return Url::cpUrl('freeform/export/merge', ['merge' => $id]);
    }
}
