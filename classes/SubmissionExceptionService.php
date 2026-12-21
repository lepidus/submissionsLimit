<?php

namespace APP\plugins\generic\submissionsLimit\classes;

use APP\core\Application;
use APP\core\Request;
use APP\facades\Repo;
use APP\plugins\generic\submissionsLimit\SubmissionsLimitPlugin;
use APP\plugins\generic\submissionsLimit\classes\mail\mailables\SubmissionExceptionDecision;
use APP\plugins\generic\submissionsLimit\classes\mail\mailables\SubmissionExceptionRequest;
use APP\submission\Submission;
use Illuminate\Support\Facades\Mail;
use PKP\user\User;

class SubmissionExceptionService
{
    private const DECISION_TOKEN_TTL = 7 * 24 * 60 * 60;

    private Request $request;
    private SubmissionLimitDAO $dao;

    public function __construct(Request $request, ?SubmissionLimitDAO $dao = null)
    {
        $this->request = $request;
        $this->dao = $dao ?? new SubmissionLimitDAO();
    }

    public function requestException(User $user, Submission $submission, string $justification): string
    {
        if (!$submission->getData('submissionProgress')) {
            return 'invalidSubmission';
        }

        return $this->dao->withLockedUser($user->getId(), function ($author) use ($submission, $justification) {
            $activeSubmissionId = $this->dao->getActiveExceptionSubmission($author->getId());
            if ($activeSubmissionId) {
                if ($activeSubmissionId != $submission->getId()) {
                    return 'activeRequest';
                }
                return SubmissionException::isGranted($author, $submission) ? 'granted' : 'pending';
            }

            $editors = $this->dao->getSectionEditors($submission);
            if (!$editors) {
                return 'noSectionEditors';
            }

            $token = bin2hex(random_bytes(32));
            $this->dao->saveExceptionRequest(
                $author,
                $submission->getId(),
                hash('sha256', $token),
                time() + self::DECISION_TOKEN_TTL
            );
            $this->sendExceptionRequestEmail($author, $submission, $justification, $token, $editors);

            return 'pending';
        });
    }

    public function grantException(int $userId, Submission $submission, string $token): string
    {
        return $this->decideException($userId, $submission, $token, null);
    }

    public function rejectException(int $userId, Submission $submission, string $token, string $rejectionJustification): string
    {
        return $this->decideException($userId, $submission, $token, $rejectionJustification);
    }

    public function getDecisionStatus(int $userId, Submission $submission, string $token): string
    {
        return $this->validateDecision(Repo::user()->get($userId), $submission, $token);
    }

    private function decideException(
        int $userId,
        Submission $submission,
        string $token,
        ?string $rejectionJustification
    ): string {
        return $this->dao->withLockedUser($userId, function ($author) use ($submission, $token, $rejectionJustification) {
            $status = $this->validateDecision($author, $submission, $token);
            if ($status !== 'pending') {
                return $status;
            }

            if ($rejectionJustification !== null) {
                $this->dao->rejectException($author);
                $result = 'rejected';
            } else {
                $this->dao->grantException($author, $submission->getId());
                $result = 'granted';
            }

            $this->sendExceptionDecisionEmail($author, $submission, $result, $rejectionJustification);
            return $result;
        });
    }

    private function validateDecision(?User $author, Submission $submission, string $token): string
    {
        if (!$author || !$submission->getData('submissionProgress')
            || !SubmissionException::isDecisionTokenCurrent((int) $author->getData(SubmissionException::TOKEN_EXPIRES_AT))
            || !hash_equals($author->getData(SubmissionException::TOKEN_HASH) ?? '', hash('sha256', $token))) {
            return 'invalidLink';
        }

        $submissionId = (int) $submission->getId();
        if ((int) $author->getData(SubmissionException::GRANTED_SUBMISSION) === $submissionId) {
            return 'alreadyGranted';
        }

        return (int) $author->getData(SubmissionException::REQUESTED_SUBMISSION) === $submissionId
            ? 'pending'
            : 'invalidLink';
    }

    private function sendExceptionDecisionEmail(
        User $author,
        Submission $submission,
        string $result,
        ?string $rejectionJustification
    ): void {
        $context = $this->request->getContext();
        $emailTemplate = Repo::emailTemplate()->getByKey(
            $context->getId(),
            'SUBMISSION_LIMIT_EXCEPTION_DECISION'
        );
        $emailData = [
            'authorName' => htmlspecialchars($author->getFullName(), ENT_QUOTES, 'UTF-8'),
            'decisionMessage' => htmlspecialchars(
                __('emails.submissionLimitExceptionDecision.' . $result),
                ENT_QUOTES,
                'UTF-8'
            ),
            'rejectionJustification' => '',
        ];
        $body = $emailTemplate->getLocalizedData('body') ?? '';
        if ($rejectionJustification !== null) {
            $label = htmlspecialchars(__('emails.submissionLimitExceptionDecision.rejectionJustification'), ENT_QUOTES, 'UTF-8');
            $justification = htmlspecialchars($rejectionJustification, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $emailData['rejectionJustification'] = "<p><strong>{$label}</strong><br>{$justification}</p>";

            if (!str_contains($body, '{$rejectionJustification}')) {
                $body .= '{$rejectionJustification}';
            }
        }

        $email = new SubmissionExceptionDecision($context, $submission, $emailData);
        $email->from($context->getData('contactEmail'), $context->getData('contactName'));
        $email->to($author->getEmail(), $author->getFullName());
        $email->subject($emailTemplate->getLocalizedData('subject'));
        $email->body($body);

        Mail::send($email);
    }

    private function sendExceptionRequestEmail(
        User $author,
        Submission $submission,
        string $justification,
        string $token,
        array $editors
    ): void {
        $context = $this->request->getContext();
        $grantUrl = $this->request->getDispatcher()->url(
            $this->request,
            Application::ROUTE_PAGE,
            $context->getPath(),
            SubmissionsLimitPlugin::DECISION_PAGE,
            'decision',
            [$submission->getId(), 'grant', $author->getId(), $token]
        );
        $rejectUrl = $this->request->getDispatcher()->url(
            $this->request,
            Application::ROUTE_PAGE,
            $context->getPath(),
            SubmissionsLimitPlugin::DECISION_PAGE,
            'decision',
            [$submission->getId(), 'reject', $author->getId(), $token]
        );
        $escapeString = fn ($value) => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        $emailTemplate = Repo::emailTemplate()->getByKey(
            $context->getId(),
            'SUBMISSION_LIMIT_EXCEPTION_REQUEST'
        );
        $emailData = [
            'authorName' => $escapeString($author->getFullName()),
            'authorUsername' => $escapeString($author->getData('userName')),
            'justification' => nl2br($escapeString($justification)),
            'grantUrl' => $escapeString($grantUrl),
            'rejectUrl' => $escapeString($rejectUrl),
        ];

        $email = new SubmissionExceptionRequest($context, $submission, $emailData);
        $email->from($context->getData('contactEmail'), $context->getData('contactName'));
        $email->to(array_map(
            fn (User $editor) => [
                'email' => $editor->getEmail(),
                'name' => $editor->getFullName()
            ],
            $editors
        ));
        $email->subject($emailTemplate->getLocalizedData('subject'));
        $email->body($emailTemplate->getLocalizedData('body'));

        Mail::send($email);
    }
}
