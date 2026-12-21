<?php

namespace APP\plugins\generic\submissionsLimit\classes\mail\mailables;

use APP\submission\Submission;
use PKP\context\Context;
use PKP\mail\Mailable;
use PKP\mail\traits\Configurable;
use PKP\security\Role;

class SubmissionExceptionDecision extends Mailable
{
    use Configurable;

    protected static ?string $name = 'emails.submissionLimitExceptionDecision.name';
    protected static ?string $description = 'emails.submissionLimitExceptionDecision.description';
    protected static ?string $emailTemplateKey = 'SUBMISSION_LIMIT_EXCEPTION_DECISION';
    protected static array $fromRoleIds = [Role::ROLE_ID_MANAGER];
    protected static array $toRoleIds = [Role::ROLE_ID_AUTHOR];

    public function __construct(Context $context, Submission $submission, array $variables)
    {
        parent::__construct([$context, $submission]);
        $this->addData($variables);
    }

    public static function getDataDescriptions(): array
    {
        return [
            'authorName' => __('emails.submissionLimitExceptionRequest.authorName'),
            'decisionMessage' => __('emails.submissionLimitExceptionDecision.decisionMessage'),
            'rejectionJustification' => __('emails.submissionLimitExceptionDecision.rejectionJustification'),
        ];
    }
}
