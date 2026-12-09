<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use CraftCms\Cms\Support\Facades\Elements;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Solspace\Freeform\Elements\SpamSubmission;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Services\SpamSubmissionsService;
use Solspace\Freeform\Services\StatusesService;
use Solspace\Freeform\Services\SubmissionsService;
use Solspace\Freeform\Services\SubmissionUndoService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 CP: element-index mutations.
 *
 * `native-index.js` + Craft 5 `element-index.js` hit set-status / undo / undo-history /
 * spam review here. Index/edit HTML + export/save/delete/allow/block-ip live on
 * {@see SubmissionsPageController}.
 */
final class SubmissionsIndexMutationsController
{
    use ReadsRequestBody;
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly SubmissionsService $submissions,
        private readonly SpamSubmissionsService $spamSubmissions,
        private readonly StatusesService $statuses,
        private readonly SubmissionUndoService $undo,
    ) {}

    public function setStatus(Request $request, bool $spam = false): JsonResponse
    {
        $post = $this->bodyOrAll($request);
        $submissionId = filter_var($post['submissionId'] ?? null, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $statusId = filter_var($post['statusId'] ?? null, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (false === $submissionId || false === $statusId) {
            throw new BadRequestHttpException('Invalid submission or status ID.');
        }

        $submission = $this->service($spam)->getSubmissionById($submissionId);
        if (!$submission || $submission->isHidden || $submission->trashed) {
            throw new NotFoundHttpException(Freeform::t('Submission not found'));
        }

        if (!$submission->getIsEditable()) {
            throw new AccessDeniedHttpException('User is not permitted to change this submission’s status.');
        }

        if (!$this->statuses->getStatusById($statusId)) {
            throw new BadRequestHttpException('Invalid status ID.');
        }

        if ($submission->statusId !== $statusId) {
            $previousStatusId = $submission->statusId;
            $submission->statusId = $statusId;
            if (!Elements::saveElement($submission)) {
                return $this->jsonPayload(['success' => false, 'message' => Freeform::t('Could not update status.')], 422);
            }
            $this->undo->record($submission, 'status', $previousStatusId);
        }

        return $this->jsonPayload(['success' => true, 'undoHistory' => $this->undo->getHistory()]);
    }

    public function undoHistory(): JsonResponse
    {
        return $this->jsonPayload(['success' => true, 'undoHistory' => $this->undo->getHistory()]);
    }

    public function undo(Request $request): JsonResponse
    {
        $post = $this->bodyOrAll($request);
        $token = $post['token'] ?? null;
        if (!\is_string($token) || !preg_match('/^[a-f0-9]{32}$/D', $token)) {
            throw new BadRequestHttpException('Invalid undo token.');
        }

        try {
            $operation = $this->undo->undo($token);
        } catch (HttpExceptionInterface $exception) {
            return $this->jsonPayload([
                'success' => false,
                'message' => $exception->getMessage(),
                'undoHistory' => $this->undo->getHistory(),
            ], $exception->getStatusCode());
        }

        return $this->jsonPayload([
            'success' => true,
            'operation' => $operation,
            'undoHistory' => $this->undo->getHistory(),
        ]);
    }

    public function review(Request $request): JsonResponse
    {
        $post = $this->bodyOrAll($request);
        $id = filter_var($post['submissionId'] ?? null, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $operation = $post['operation'] ?? null;
        if (false === $id || !\in_array($operation, ['approve', 'delete'], true)) {
            throw new BadRequestHttpException('Invalid spam review request.');
        }

        $submission = $this->spamSubmissions->getSubmissionById($id);
        if (!$submission instanceof SpamSubmission || !$submission->isSpam || $submission->isHidden || $submission->trashed) {
            throw new NotFoundHttpException('Spam submission not found.');
        }
        if (!$submission->getIsEditable()) {
            throw new AccessDeniedHttpException('User is not permitted to review this submission.');
        }

        $success = 'approve' === $operation
            ? $this->spamSubmissions->allowSpamSubmission($submission)
            : $this->spamSubmissions->delete(SpamSubmission::find()->id($id), false, false);

        if ($success) {
            $this->undo->record($submission, $operation);
        }

        return $this->jsonPayload(
            ['success' => $success, 'undoHistory' => $this->undo->getHistory()],
            $success ? 200 : 422,
        );
    }

    private function service(bool $spam): SubmissionsService
    {
        return $spam ? $this->spamSubmissions : $this->submissions;
    }

    /**
     * @return array<string, mixed>
     */
    private function bodyOrAll(Request $request): array
    {
        $post = $this->body($request);

        return [] !== $post ? $post : $request->all();
    }
}
