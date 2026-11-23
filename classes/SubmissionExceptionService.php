<?php

namespace APP\plugins\generic\submissionsLimit\classes;

use APP\core\Application;
use APP\core\Request;
use APP\plugins\generic\submissionsLimit\classes\mail\mailables\SubmissionExceptionRequest;
use APP\submission\Submission;
use Illuminate\Support\Facades\Mail;
use PKP\user\User;

class SubmissionExceptionService
{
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
            $activeSubmission = $this->dao->getActiveExceptionSubmission($author);
            if ($activeSubmission) {
                if ($activeSubmission->getId() != $submission->getId()) {
                    return 'activeRequest';
                }
                return SubmissionException::isGranted($author, $submission) ? 'granted' : 'pending';
            }

            $token = bin2hex(random_bytes(32));
            $this->dao->saveExceptionRequest($author, $submission->getId(), hash('sha256', $token));
            $this->sendExceptionRequest($author, $submission, $justification, $token);

            return 'pending';
        });
    }

    public function grantException(int $userId, Submission $submission, string $token): string
    {
        return $this->dao->withLockedUser($userId, function ($author) use ($submission, $token) {
            if (!$author || !hash_equals($author->getData(SubmissionException::TOKEN_HASH) ?? '', hash('sha256', $token))) {
                return 'invalidLink';
            }
            if ($author->getData(SubmissionException::GRANTED_SUBMISSION) == $submission->getId()) {
                return 'alreadyGranted';
            }
            if ($author->getData(SubmissionException::REQUESTED_SUBMISSION) != $submission->getId()
                || !$submission->getData('submissionProgress')) {
                return 'invalidLink';
            }

            $this->dao->grantException($author, $submission->getId());
            return 'granted';
        });
    }

    private function sendExceptionRequest(User $author, Submission $submission, string $justification, string $token): void
    {
        $context = $this->request->getContext();
        $grantUrl = $this->request->getDispatcher()->url(
            $this->request,
            Application::ROUTE_API,
            $context->getPath(),
            'submissionsLimit/exception/' . $submission->getId() . '/grant/' . $author->getId() . '/' . $token
        );
        $managers = $this->dao->getContextManagers($context->getId());
        $emailTemplate = $this->dao->getExceptionEmailTemplate($context->getId());
        $escape = fn ($value) => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');

        $email = new SubmissionExceptionRequest();
        $email->from($context->getData('contactEmail'), $context->getData('contactName'))
            ->to($managers->map(fn ($manager) => [
                'email' => $manager->getEmail(),
                'name' => $manager->getFullName(),
            ])->values()->all())
            ->subject($emailTemplate?->getLocalizedData('subject') ?? __('emails.submissionLimitExceptionRequest.subject'))
            ->body($emailTemplate?->getLocalizedData('body') ?? __('emails.submissionLimitExceptionRequest.body'))
            ->addData([
                'authorName' => $escape($author->getFullName()),
                'submissionTitle' => $escape($submission->getCurrentPublication()->getLocalizedFullTitle()),
                'justification' => nl2br($escape($justification)),
                'grantUrl' => $escape($grantUrl),
            ]);
        Mail::send($email);
    }
}
