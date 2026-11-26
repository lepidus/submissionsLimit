<?php

namespace APP\plugins\generic\submissionsLimit\tests;

use APP\plugins\generic\submissionsLimit\classes\{
    Authorship, SubmissionLimitChecker, SubmissionLimitDAO
};
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use PKP\user\User;

class SubmissionLimitCheckerTest extends TestCase
{
    private $checker;
    private $contextId = 1;
    private $singleAuthorshipLimitDays = 30;
    private $coauthorshipLimitDays = 60;

    public function setUp(): void
    {
        $this->checker = new SubmissionLimitChecker(
            $this->contextId,
            $this->singleAuthorshipLimitDays,
            $this->coauthorshipLimitDays
        );
    }

    public function testConstructorAcceptsSingleAndCoauthorshipLimits(): void
    {
        $this->assertInstanceOf(SubmissionLimitChecker::class, $this->checker);
    }

    private function setMockedSubmissionsLimitDao(array $authorships): void
    {
        $mockedDao = $this->getMockBuilder(SubmissionLimitDAO::class)
            ->onlyMethods(['getUserAuthorships'])
            ->getMock();
        $mockedDao->method('getUserAuthorships')->willReturn($authorships);

        $this->checker->setSubmissionsLimitDao($mockedDao);
    }

    private function createAuthorship(int $submissionId, int $daysFromToday, string $type): Authorship
    {
        $dateSubmitted = (new DateTimeImmutable('today'))
            ->modify(sprintf('%+d days', $daysFromToday))
            ->format('Y-m-d');

        return new Authorship($submissionId, $dateSubmitted, $type);
    }

    private function assertSubmissionInLimitResult(
        ?Authorship $expectedAuthorship,
        array $authorships,
        int $limitDays,
        string $type
    ): void {
        $retrievedAuthorship = $this->checker->userHasSubmissionInLimit(
            $authorships,
            $limitDays,
            $type
        );

        $this->assertEquals($expectedAuthorship ?? false, $retrievedAuthorship);
    }

    public function testUserHasSubmissionInLimitReturnsFirstMatchingAuthorship(): void
    {
        $expectedAuthorship = $this->createAuthorship(3, -15, Authorship::TYPE_SINGLE);
        $singleAuthorships = [
            $this->createAuthorship(1, -1, Authorship::TYPE_COAUTHOR),
            $this->createAuthorship(2, -31, Authorship::TYPE_SINGLE),
            $expectedAuthorship,
            $this->createAuthorship(4, -1, Authorship::TYPE_SINGLE),
        ];
        $this->assertSubmissionInLimitResult(
            $expectedAuthorship,
            $singleAuthorships,
            $this->singleAuthorshipLimitDays,
            Authorship::TYPE_SINGLE
        );

        $expectedAuthorship = $this->createAuthorship(7, -45, Authorship::TYPE_COAUTHOR);
        $coauthorships = [
            $this->createAuthorship(5, -1, Authorship::TYPE_SINGLE),
            $this->createAuthorship(6, -61, Authorship::TYPE_COAUTHOR),
            $expectedAuthorship,
            $this->createAuthorship(8, -1, Authorship::TYPE_COAUTHOR),
        ];
        $this->assertSubmissionInLimitResult(
            $expectedAuthorship,
            $coauthorships,
            $this->coauthorshipLimitDays,
            Authorship::TYPE_COAUTHOR
        );
    }

    public function testUserHasSubmissionInLimitReturnsFalseWithoutMatchingAuthorship(): void
    {
        $single = $this->createAuthorship(1, -1, Authorship::TYPE_SINGLE);
        $coauthor = $this->createAuthorship(2, -1, Authorship::TYPE_COAUTHOR);

        $this->assertSubmissionInLimitResult(
            null,
            [],
            $this->singleAuthorshipLimitDays,
            Authorship::TYPE_SINGLE
        );
        $this->assertSubmissionInLimitResult(
            null,
            [$coauthor],
            $this->singleAuthorshipLimitDays,
            Authorship::TYPE_SINGLE
        );
        $this->assertSubmissionInLimitResult(
            null,
            [$single],
            $this->coauthorshipLimitDays,
            Authorship::TYPE_COAUTHOR
        );
    }

    public function testUserHasSubmissionInLimitIncludesIntervalBoundaries(): void
    {
        $expectedAuthorship = $this->createAuthorship(1, 0, Authorship::TYPE_SINGLE);
        $this->assertSubmissionInLimitResult(
            $expectedAuthorship,
            [$expectedAuthorship],
            $this->singleAuthorshipLimitDays,
            Authorship::TYPE_SINGLE
        );

        $expectedAuthorship = $this->createAuthorship(2, -30, Authorship::TYPE_SINGLE);
        $this->assertSubmissionInLimitResult(
            $expectedAuthorship,
            [$expectedAuthorship],
            $this->singleAuthorshipLimitDays,
            Authorship::TYPE_SINGLE
        );

        $expectedAuthorship = $this->createAuthorship(3, 0, Authorship::TYPE_COAUTHOR);
        $this->assertSubmissionInLimitResult(
            $expectedAuthorship,
            [$expectedAuthorship],
            $this->coauthorshipLimitDays,
            Authorship::TYPE_COAUTHOR
        );

        $expectedAuthorship = $this->createAuthorship(4, -60, Authorship::TYPE_COAUTHOR);
        $this->assertSubmissionInLimitResult(
            $expectedAuthorship,
            [$expectedAuthorship],
            $this->coauthorshipLimitDays,
            Authorship::TYPE_COAUTHOR
        );
    }

    public function testUserIsUnderLimitChecksSingleAuthorshipFirst(): void
    {
        $coauthorship = $this->createAuthorship(1, -10, Authorship::TYPE_COAUTHOR);
        $singleAuthorship = $this->createAuthorship(2, -10, Authorship::TYPE_SINGLE);
        $this->setMockedSubmissionsLimitDao([$coauthorship, $singleAuthorship]);

        $this->assertEquals($singleAuthorship, $this->checker->userIsUnderLimit(new User()));
    }

    public function testUserIsUnderLimitConsidersCoauthorshipWhenSingleIsOutsideLimit(): void
    {
        $singleAuthorship = $this->createAuthorship(1, -31, Authorship::TYPE_SINGLE);
        $coauthorship = $this->createAuthorship(2, -45, Authorship::TYPE_COAUTHOR);
        $this->setMockedSubmissionsLimitDao([$singleAuthorship, $coauthorship]);

        $this->assertEquals($coauthorship, $this->checker->userIsUnderLimit(new User()));
    }

    public function testUserIsUnderLimitReturnsFalseWhenAuthorshipsAreOutsideLimits(): void
    {
        $singleAuthorship = $this->createAuthorship(1, -31, Authorship::TYPE_SINGLE);
        $coauthorship = $this->createAuthorship(2, -61, Authorship::TYPE_COAUTHOR);
        $this->setMockedSubmissionsLimitDao([$singleAuthorship, $coauthorship]);

        $this->assertFalse($this->checker->userIsUnderLimit(new User()));
    }

    public function testUserIsUnderLimitReturnsFalseWithoutAuthorships(): void
    {
        $this->setMockedSubmissionsLimitDao([]);

        $this->assertFalse($this->checker->userIsUnderLimit(new User()));
    }

    public function testGetSubmissionRenewalDay(): void
    {
        $singleAuthorship = $this->createAuthorship(1, -15, Authorship::TYPE_SINGLE);
        $coAuthorship = $this->createAuthorship(1, -30, Authorship::TYPE_COAUTHOR);

        $expectedRenewalDaySingle = (new DateTimeImmutable('today'))
            ->modify('+16 days')
            ->format('Y-m-d');
        $expectedRenewalDayCoauthor = (new DateTimeImmutable('today'))
            ->modify('+31 days')
            ->format('Y-m-d');

        $this->assertEquals(
            $expectedRenewalDaySingle,
            $this->checker->getRenewalDay($singleAuthorship, $this->singleAuthorshipLimitDays, $this->coauthorshipLimitDays)
        );
        $this->assertEquals(
            $expectedRenewalDayCoauthor,
            $this->checker->getRenewalDay($coAuthorship, $this->singleAuthorshipLimitDays, $this->coauthorshipLimitDays)
        );
    }
}
