<?php

namespace APP\plugins\generic\submissionsLimit\tests;

use APP\server\Server;
use APP\plugins\generic\submissionsLimit\classes\Authorship;
use PHPUnit\Framework\TestCase;

class AuthorshipTest extends TestCase
{
    private $authorship;
    private $submissionId = 1233;
    private $dateSubmitted = '2026-11-13';
    private $renewalDay = '2026-12-13';

    public function setUp(): void
    {
        $this->authorship = new Authorship(
            $this->submissionId,
            $this->dateSubmitted,
            Authorship::TYPE_SINGLE
        );
        $this->authorship->setData('renewalDay', $this->renewalDay);
    }

    public function testGetAuthorshipData(): void
    {
        $this->assertEquals($this->submissionId, $this->authorship->getData('submissionId'));
        $this->assertEquals($this->dateSubmitted, $this->authorship->getData('dateSubmitted'));
        $this->assertEquals(Authorship::TYPE_SINGLE, $this->authorship->getData('type'));
    }

    public function testGetDateSubmittedInFormat(): void
    {
        $context = new Server();

        $context->setData('dateFormatShort', 'Y-m-d', 'en');
        $expectedDateSubmitted = '2026-11-13';
        $this->assertEquals($expectedDateSubmitted, $this->authorship->getDateSubmittedInFormat($context));

        $context->setData('dateFormatShort', 'd/m/Y', 'en');
        $expectedDateSubmitted = '13/11/2026';
        $this->assertEquals($expectedDateSubmitted, $this->authorship->getDateSubmittedInFormat($context));
    }

    public function testGetRenewalDayInFormat(): void
    {
        $context = new Server();

        $context->setData('dateFormatShort', 'Y-m-d', 'en');
        $expectedRenewalDay = '2026-12-13';
        $this->assertEquals($expectedRenewalDay, $this->authorship->getRenewalDayInFormat($context));

        $context->setData('dateFormatShort', 'd/m/Y', 'en');
        $expectedRenewalDay = '13/12/2026';
        $this->assertEquals($expectedRenewalDay, $this->authorship->getRenewalDayInFormat($context));
    }
}
