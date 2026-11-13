<?php

namespace APP\plugins\generic\submissionsLimit\classes;

use APP\plugins\generic\submissionsLimit\classes\SubmissionLimitDAO;
use DateTimeImmutable;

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

    public function userHasSubmissionInLimit(array $authorships, int $limitDays, string $type): Authorship|false
    {
        $today = new DateTimeImmutable('today');
        $firstDayInLimit = $today->modify("-{$limitDays} days");

        foreach ($authorships as $authorship) {
            if ($authorship->getData('type') !== $type) {
                continue;
            }

            $dateSubmitted = (new DateTimeImmutable($authorship->getData('dateSubmitted')))->setTime(0, 0);
            if ($dateSubmitted >= $firstDayInLimit && $dateSubmitted <= $today) {
                return $authorship;
            }
        }

        return false;
    }
}
