<?php

namespace APP\plugins\generic\submissionsLimit\classes;

use APP\plugins\generic\submissionsLimit\classes\SubmissionLimitDAO;

class SubmissionLimitChecker
{
    private int $singleAuthorshipLimitDays;
    private int $coauthorshipLimitDays;
    private SubmissionLimitDAO $dao;

    public function __construct(int $singleAuthorshipLimitDays, int $coauthorshipLimitDays)
    {
        $this->singleAuthorshipLimitDays = $singleAuthorshipLimitDays;
        $this->coauthorshipLimitDays = $coauthorshipLimitDays;
        $this->dao = new SubmissionLimitDAO();
    }

    public function setSubmissionsLimitDao(SubmissionLimitDAO $dao)
    {
        $this->dao = $dao;
    }
}
