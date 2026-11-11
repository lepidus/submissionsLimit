<?php

namespace APP\plugins\generic\submissionsLimit\tests;

use APP\plugins\generic\submissionsLimit\classes\Authorship;
use PHPUnit\Framework\TestCase;

class AuthorshipTest extends TestCase
{
    private $authorship;
    private $submissionId = 1233;
    private $dateSubmitted = '2026-11-11';

    public function setUp(): void
    {
        $this->authorship = new Authorship(
            $this->submissionId,
            $this->dateSubmitted,
            Authorship::TYPE_SINGLE
        );
    }

    public function testGetAuthorshipData(): void
    {
        $this->assertEquals($this->submissionId, $this->authorship->getData('submissionId'));
        $this->assertEquals($this->dateSubmitted, $this->authorship->getData('dateSubmitted'));
        $this->assertEquals(Authorship::TYPE_SINGLE, $this->authorship->getData('type'));
    }
}
