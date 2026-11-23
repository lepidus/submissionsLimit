<?php

namespace APP\plugins\generic\submissionsLimit\classes;

use APP\facades\Repo;
use APP\submission\Submission;
use PKP\user\User;

class SubmissionException
{
    public const REQUESTED_SUBMISSION = 'submissionsLimitExceptionRequested';
    public const GRANTED_SUBMISSION = 'submissionsLimitExceptionGranted';
    public const TOKEN_HASH = 'submissionsLimitExceptionTokenHash';

    public static function getActiveSubmission(User $user): ?Submission
    {
        $submissionId = $user->getData(self::REQUESTED_SUBMISSION)
            ?: $user->getData(self::GRANTED_SUBMISSION);
        if (!$submissionId) {
            return null;
        }

        $submission = Repo::submission()->get((int) $submissionId);

        // Completed or deleted drafts no longer prevent a new request.
        return $submission && $submission->getData('submissionProgress') ? $submission : null;
    }

    public static function isGranted(User $user, Submission $submission): bool
    {
        return (int) $user->getData(self::GRANTED_SUBMISSION) === (int) $submission->getId()
            && (bool) $submission->getData('submissionProgress');
    }
}
