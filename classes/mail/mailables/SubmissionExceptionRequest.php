<?php

namespace APP\plugins\generic\submissionsLimit\classes\mail\mailables;

use PKP\mail\Mailable;
use PKP\mail\traits\Configurable;
use PKP\security\Role;

class SubmissionExceptionRequest extends Mailable
{
    use Configurable;

    protected static ?string $name = 'emails.submissionLimitExceptionRequest.name';
    protected static ?string $description = 'emails.submissionLimitExceptionRequest.description';
    protected static ?string $emailTemplateKey = 'SUBMISSION_LIMIT_EXCEPTION_REQUEST';
    protected static array $fromRoleIds = [Role::ROLE_ID_AUTHOR];
    protected static array $toRoleIds = [Role::ROLE_ID_MANAGER];

    public static function getDataDescriptions(): array
    {
        return [
            'authorName' => __('emails.submissionLimitExceptionRequest.authorName'),
            'submissionTitle' => __('emailTemplate.variable.submission.submissionTitle'),
            'justification' => __('emails.submissionLimitExceptionRequest.justification'),
            'grantUrl' => __('emails.submissionLimitExceptionRequest.grantUrl'),
        ];
    }
}
