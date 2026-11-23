<?php

namespace APP\plugins\generic\submissionsLimit\classes;

use PKP\core\DataObject;
use PKP\context\Context;
use APP\facades\Repo;

class Authorship extends DataObject
{
    public const TYPE_SINGLE = 'single';
    public const TYPE_COAUTHOR = 'coauthor';

    public function __construct(int $submissionId, string $dateSubmitted, string $type)
    {
        $this->setAllData([
            'submissionId' => $submissionId,
            'dateSubmitted' => $dateSubmitted,
            'type' => $type
        ]);
    }

    public function getSubmissionTitle(): string
    {
        $submission = Repo::submission()->get($this->getData('submissionId'));

        if (!$submission) {
            return '';
        }

        $publication = $submission->getCurrentPublication();
        return $publication->getLocalizedFullTitle() ?? '';
    }

    public function getDateSubmittedInFormat(Context $context): string
    {
        return $this->getDateInFormat($context, 'dateSubmitted');
    }

    public function getRenewalDayInFormat(Context $context): string
    {
        return $this->getDateInFormat($context, 'renewalDay');
    }

    private function getDateInFormat(Context $context, string $dateField): string
    {
        $dateFormatShort = $context->getLocalizedDateFormatShort();
        $date = strtotime($this->getData($dateField));

        return date($dateFormatShort, $date);
    }
}
