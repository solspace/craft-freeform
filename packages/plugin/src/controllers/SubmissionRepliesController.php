<?php

namespace Solspace\Freeform\controllers;

use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Submissions\ReplyValidationException;
use Solspace\Freeform\Records\SubmissionReplyRecord;
use Solspace\Freeform\Services\SubmissionReplyService;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

class SubmissionRepliesController extends BaseController
{
    public function actionSend(): Response
    {
        // Craft can include POST parameters in its request log context.
        array_push(\Craft::$app->getSecurity()->sensitiveKeywords, 'body', 'cc', 'bcc');

        $service = new SubmissionReplyService();
        $submission = $this->requireReplySubmission($service);

        $author = \Craft::$app->getUser()->getIdentity();
        $authorName = $author->getFriendlyName() ?: ($author->username ?? $author->email);

        try {
            if (null !== $this->request->getBodyParam('replyId')) {
                $reply = $service->retry($submission, $this->positiveInteger('replyId'), $this->positiveInteger('attempt'), $authorName, $author->id);
            } else {
                $reply = $service->send(
                    $submission,
                    $authorName,
                    $this->stringParam('requestKey'),
                    $this->stringParam('recipient'),
                    $this->stringParam('subject'),
                    $this->stringParam('body'),
                    cc: $this->stringParam('cc', ''),
                    bcc: $this->stringParam('bcc', ''),
                    senderId: $author->id,
                );
            }
        } catch (ReplyValidationException $exception) {
            $this->response->statusCode = $exception->statusCode;

            return $this->asJson([
                'message' => $exception->getMessage(),
                'errors' => [$exception->field => [$exception->getMessage()]],
            ]);
        }

        if (SubmissionReplyRecord::SENT === $reply->status) {
            \Craft::$app->getElements()->invalidateCachesForElement($submission);
        }

        return $this->asJson([
            'status' => $reply->status,
            'message' => $reply->getStatusLabel(),
            'requestKey' => bin2hex(random_bytes(16)),
            ...$this->getReplyPanelData($submission, $service),
        ]);
    }

    public function actionSetReplyNeeded(): Response
    {
        $service = new SubmissionReplyService();
        $submission = $this->requireReplySubmission($service);
        if (!$service->allowsReplyDismissal()) {
            throw new ForbiddenHttpException();
        }

        $needed = $this->stringParam('needed');
        if (!\in_array($needed, ['0', '1'], true)) {
            throw new BadRequestHttpException(Freeform::t('Invalid submission reply request.'));
        }

        if ('0' === $needed && !$service->getRecipients($submission)) {
            throw new ForbiddenHttpException();
        }

        if ('replied' !== $service->getReplyState($submission, (bool) $service->getLatestSent($submission->id))) {
            $service->setReplyNeeded($submission, '1' === $needed);
            \Craft::$app->getElements()->invalidateCachesForElement($submission);
        }

        return $this->asJson($this->getReplyPanelData($submission, $service));
    }

    private function requireReplySubmission(SubmissionReplyService $service): Submission
    {
        $this->requireCpRequest();
        $this->requirePostRequest();
        $this->requirePermission('accessPlugin-freeform');

        $submission = $this->getSubmissionsService()->getSubmissionById($this->positiveInteger('submissionId'));
        if (!$submission) {
            throw new NotFoundHttpException();
        }

        if (!$service->canView($submission) || !$service->canSend()) {
            throw new ForbiddenHttpException();
        }

        return $submission;
    }

    private function getReplyPanelData(Submission $submission, SubmissionReplyService $service): array
    {
        $history = $service->getHistory($submission->id);
        $responseSummary = $service->getResponseSummary($history);
        $recipients = $service->getRecipients($submission);
        $replyState = $service->getReplyState($submission, $responseSummary['sentCount'] > 0);
        $showReplyTracking = $service->expectsReplies() && ('pending' !== $replyState || $recipients);

        return [
            'replyState' => $replyState,
            'showReplyTracking' => $showReplyTracking,
            'showReplyNeededAction' => $service->allowsReplyDismissal() && 'replied' !== $replyState && (bool) $recipients,
            'summaryHtml' => $this->view->renderTemplate('freeform/submissions/_reply-summary', [
                'responseSummary' => $responseSummary,
                'showReplyTracking' => $showReplyTracking,
                'replyState' => $replyState,
                'hasPurgedReplies' => $submission->hasPurgedReplies,
                'submittedAt' => $submission->dateCreated,
            ]),
            'historyHtml' => $this->view->renderTemplate('freeform/submissions/_reply-history', [
                'history' => $history,
                'senderProfileUrls' => $service->getSenderProfileUrls($history),
                'recipients' => $recipients,
                'canSend' => true,
            ]),
        ];
    }

    private function positiveInteger(string $name): int
    {
        $value = $this->request->getBodyParam($name);
        if ((!\is_int($value) && !\is_string($value)) || !filter_var($value, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
            throw new BadRequestHttpException(Freeform::t('Invalid submission reply request.'));
        }

        return (int) $value;
    }

    private function stringParam(string $name, ?string $default = null): string
    {
        $value = $this->request->getBodyParam($name, $default);
        if (!\is_string($value)) {
            throw new BadRequestHttpException(Freeform::t('Invalid submission reply request.'));
        }

        return $value;
    }
}
