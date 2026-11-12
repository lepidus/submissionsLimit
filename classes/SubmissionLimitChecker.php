<?php

namespace APP\plugins\generic\submissionsLimit\classes;

class SubmissionLimitChecker
{
    private int $singleAuthorshipLimitDays;
    private int $coauthorshipLimitDays;

    public function __construct(int $singleAuthorshipLimitDays, int $coauthorshipLimitDays)
    {
        $this->singleAuthorshipLimitDays = $singleAuthorshipLimitDays;
        $this->coauthorshipLimitDays = $coauthorshipLimitDays;
    }
}
