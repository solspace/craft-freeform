<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use CraftCms\Cms\Support\Facades\ElementCaches;
use CraftCms\Cms\View\TemplateMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Library\Cp\NativeClientScreen;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Submissions\ReplyValidationException;
use Solspace\Freeform\Records\SubmissionReplyRecord;
use Solspace\Freeform\Services\SubmissionReplyService;
use Solspace\Freeform\Services\SubmissionsService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use function CraftCms\Cms\currentUserElement;
use function CraftCms\Cms\template;

final class SubmissionRepliesController
{
    use ReadsRequestBody;

    public function __construct(private readonly SubmissionReplyService $service, private readonly SubmissionsService $submissions) {}

    public function send(Request $request): JsonResponse
    {
        $data = $this->body($request);
        $service = $this->service;
        $submission = $this->requireReplySubmission($data);

        $author = currentUserElement();
        $authorName = $author->getFriendlyName() ?: ($author->username ?? $author->email);

        try {
            if (isset($data['replyId'])) {
                $reply = $service->retry($submission, $this->positiveInteger($data, 'replyId'), $this->positiveInteger($data, 'attempt'), $authorName, $author->id);
            } else {
                $reply = $service->send(
                    $submission,
                    $authorName,
                    $this->stringParam($data, 'requestKey'),
                    $this->stringParam($data, 'recipient'),
                    $this->stringParam($data, 'subject'),
                    $this->stringParam($data, 'body'),
                    cc: $this->stringParam($data, 'cc', ''),
                    bcc: $this->stringParam($data, 'bcc', ''),
                    senderId: $author->id,
                );
            }
        } catch (ReplyValidationException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'errors' => [$exception->field => [$exception->getMessage()]],
            ], $exception->getStatusCode());
        }

        if (SubmissionReplyRecord::SENT === $reply->status) {
            ElementCaches::invalidateForElement($submission);
        }

        return response()->json([
            'status' => $reply->status,
            'message' => $reply->getStatusLabel(),
            'requestKey' => bin2hex(random_bytes(16)),
            ...$this->getReplyPanelData($submission, $service),
        ]);
    }

    public function setReplyNeeded(Request $request): JsonResponse
    {
        $data = $this->body($request);
        $service = $this->service;
        $submission = $this->requireReplySubmission($data);
        if (!$service->allowsReplyDismissal()) {
            throw new AccessDeniedHttpException();
        }

        $needed = $this->stringParam($data, 'needed');
        if (!\in_array($needed, ['0', '1'], true)) {
            throw new BadRequestHttpException(Freeform::t('Invalid submission reply request.'));
        }

        if ('0' === $needed && !$service->getRecipients($submission)) {
            throw new AccessDeniedHttpException();
        }

        if ('replied' !== $service->getReplyState($submission, (bool) $service->getLatestSent($submission->id))) {
            $author = currentUserElement();
            $authorName = $author?->getFriendlyName() ?: ($author->username ?? $author->email ?? null);
            $service->setReplyNeeded($submission, '1' === $needed, $authorName, $author?->id);
            ElementCaches::invalidateForElement($submission);
        }

        return response()->json($this->getReplyPanelData($submission, $service));
    }

    private function requireReplySubmission(#[\SensitiveParameter] array $data): Submission
    {
        PermissionHelper::requirePermission('accessPlugin-freeform');

        $submission = $this->submissions->getSubmissionById($this->positiveInteger($data, 'submissionId'));
        if (!$submission) {
            throw new NotFoundHttpException();
        }

        if (!$this->service->canView($submission) || !$this->service->canSend()) {
            throw new AccessDeniedHttpException();
        }

        return $submission;
    }

    private function getReplyPanelData(Submission $submission, SubmissionReplyService $service): array
    {
        $history = $service->getHistory($submission->id);
        $responseSummary = $service->getResponseSummary($history);
        $senderProfileUrls = $service->getSenderProfileUrls($history);
        $recipients = $service->getRecipients($submission);
        $replyState = $service->getReplyState($submission, $responseSummary['sentCount'] > 0);
        $showReplyTracking = $service->expectsReplies() && ('pending' !== $replyState || $recipients);

        return [
            'replyState' => $replyState,
            'showReplyTracking' => $showReplyTracking,
            'showReplyNeededAction' => $service->allowsReplyDismissal() && 'replied' !== $replyState && (bool) $recipients,
            'summaryHtml' => template('freeform/submissions/_reply-summary', [
                'responseSummary' => $responseSummary,
                'senderProfileUrls' => $senderProfileUrls,
                'showReplyTracking' => $showReplyTracking,
                'replyState' => $replyState,
                'linkTestReplies' => NativeClientScreen::isEnabled(),
                'hasPurgedReplies' => $submission->hasPurgedReplies,
                'submittedAt' => $submission->dateCreated,
                'replyDismissal' => 'dismissed' === $replyState && !$history ? $service->getReplyDismissal($submission, currentUserElement()) : null,
            ], TemplateMode::Cp),
            'historyHtml' => template('freeform/submissions/_reply-history', [
                'history' => $history,
                'senderProfileUrls' => $senderProfileUrls,
                'recipients' => $recipients,
                'canSend' => true,
            ], TemplateMode::Cp),
        ];
    }

    private function positiveInteger(#[\SensitiveParameter] array $data, string $name): int
    {
        $value = $data[$name] ?? null;
        if ((!\is_int($value) && !\is_string($value)) || !filter_var($value, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
            throw new BadRequestHttpException(Freeform::t('Invalid submission reply request.'));
        }

        return (int) $value;
    }

    private function stringParam(#[\SensitiveParameter] array $data, string $name, ?string $default = null): string
    {
        $value = $data[$name] ?? $default;
        if (!\is_string($value)) {
            throw new BadRequestHttpException(Freeform::t('Invalid submission reply request.'));
        }

        return $value;
    }
}
