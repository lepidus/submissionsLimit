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
    public const TOKEN_EXPIRES_AT = 'submissionsLimitExceptionTokenExpiresAt';

    public static function isDecisionTokenCurrent(int $expiresAt): bool
    {
        return $expiresAt > time();
    }

    public static function getActiveSubmission(User $user): ?int
    {
        return (new SubmissionLimitDAO())->getActiveExceptionSubmission($user->getId());
    }

    public static function isGranted(User $user, Submission $submission): bool
    {
        return (int) $user->getData(self::GRANTED_SUBMISSION) === (int) $submission->getId()
            && (bool) $submission->getData('submissionProgress');
    }
}
