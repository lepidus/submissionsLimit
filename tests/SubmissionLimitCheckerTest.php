<?php

namespace APP\plugins\generic\submissionsLimit\tests;

use APP\plugins\generic\submissionsLimit\classes\{
    SubmissionLimitChecker, SubmissionLimitDAO
};
use PHPUnit\Framework\TestCase;

class SubmissionLimitCheckerTest extends TestCase
{
    private $checker;
    private $singleAuthorshipLimitDays = 30;
    private $coauthorshipLimitDays = 60;

    public function setUp(): void
    {
        $this->checker = new SubmissionLimitChecker(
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
            ->addMethods(['getUserAuthorships'])
            ->getMock();
        $mockedDao->method('getUserAuthorships')->willReturn($authorships);

        $this->checker->setSubmissionsLimitDao($mockedDao);
    }

    // Método userHasSubmissionInLimit, recebe:
    // lista de Authorship's do usuário
    // número de dias definido pro limite
    // tipo do limite (Authorship::TYPE_SINGLE ou Authorship::TYPE_COAUTHOR)
    // verifica se dentro dos authorships existe um que caiba no limite de tempo
    // limite de tempo é do dia atual até numDias atrás
    // retorna falso caso não haja submissão no limite
    // retorna um Authorship, caso haja um dentro do limite (o primeiro encontrado)

    // Método userIsUnderLimit, recebe:
    // Objeto do usuário
    // Usa o método userHasSubmissionInLimit, primeiro pra verificar se há submissão dentro do intervalo de autoria única,
    // em seguida para o intervalo de coautoria.
    // retorna falso caso não haja submissão nos limites
    // retorna um Authorship, conforme retornado pelo método userHasSubmissionInLimit
}
