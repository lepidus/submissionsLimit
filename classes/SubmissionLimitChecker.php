
<?php

namespace APP\plugins\generic\submissionsLimit\classes;

use APP\plugins\generic\submissionsLimit\classes\SubmissionLimitDAO;
use DateTimeImmutable;
use PKP\user\User;

class SubmissionLimitChecker
{
    private int $contextId;
    private int $singleAuthorshipLimitDays;
    private int $coauthorshipLimitDays;
    private SubmissionLimitDAO $dao;

    public function __construct(int $contextId, int $singleAuthorshipLimitDays, int $coauthorshipLimitDays)
    {
        $this->contextId = $contextId;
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

    public function userIsUnderLimit(User $user): Authorship|false
    {
        $authorships = $this->dao->getUserAuthorships($this->contextId, $user);

        $singleAuthorship = $this->userHasSubmissionInLimit(
            $authorships,
            $this->singleAuthorshipLimitDays,
            Authorship::TYPE_SINGLE
        );
        if ($singleAuthorship !== false) {
            return $singleAuthorship;
        }

        return $this->userHasSubmissionInLimit(
            $authorships,
            $this->coauthorshipLimitDays,
            Authorship::TYPE_COAUTHOR
        );
    }

    public function getRenewalDay(
        Authorship $authorship,
        int $singleAuthorshipLimitDays,
        int $coauthorshipLimitDays
    ): string {
        $limitDays = $authorship->getData('type') === Authorship::TYPE_SINGLE
            ? $singleAuthorshipLimitDays
            : $coauthorshipLimitDays;

        return (new DateTimeImmutable($authorship->getData('dateSubmitted')))
            ->modify('+' . ($limitDays + 1) . ' days')
            ->format('Y-m-d');
    }
}
