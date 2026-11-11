<?php

namespace APP\plugins\generic\submissionsLimit\classes;

use PKP\core\DataObject;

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
}
