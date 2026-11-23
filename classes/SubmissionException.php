<?php

namespace APP\plugins\generic\submissionsLimit\classes;

use APP\submission\Submission;
use PKP\user\User;

class SubmissionException
{
    public const REQUESTED_SUBMISSION = 'submissionsLimitExceptionRequested';
    public const GRANTED_SUBMISSION = 'submissionsLimitExceptionGranted';
    public const TOKEN_HASH = 'submissionsLimitExceptionTokenHash';

    public static function getActiveSubmission(User $user): ?Submission
    {
        return (new SubmissionLimitDAO())->getActiveExceptionSubmission($user);
    }

    public static function isGranted(User $user, Submission $submission): bool
    {
        return (int) $user->getData(self::GRANTED_SUBMISSION) === (int) $submission->getId()
            && (bool) $submission->getData('submissionProgress');
    }
}
