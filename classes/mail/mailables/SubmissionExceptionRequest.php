<?php

namespace APP\plugins\generic\submissionsLimit\classes\mail\mailables;

use PKP\mail\Mailable;
use PKP\mail\traits\Configurable;
use PKP\security\Role;
use PKP\context\Context;
use APP\submission\Submission;

class SubmissionExceptionRequest extends Mailable
{
    use Configurable;

    protected static ?string $name = 'emails.submissionLimitExceptionRequest.name';
    protected static ?string $description = 'emails.submissionLimitExceptionRequest.description';
    protected static ?string $emailTemplateKey = 'SUBMISSION_LIMIT_EXCEPTION_REQUEST';
    protected static array $fromRoleIds = [Role::ROLE_ID_AUTHOR];
    protected static array $toRoleIds = [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR];

    public function __construct(Context $context, Submission $submission, array $variables)
    {
        parent::__construct([$context, $submission]);
        $this->addData($variables);
    }

    public static function getDataDescriptions(): array
    {
        return [
            'authorName' => __('emails.submissionLimitExceptionRequest.authorName'),
            'justification' => __('emails.submissionLimitExceptionRequest.justification'),
            'grantUrl' => __('emails.submissionLimitExceptionRequest.grantUrl'),
            'rejectUrl' => __('emails.submissionLimitExceptionRequest.rejectUrl'),
        ];
    }
}
