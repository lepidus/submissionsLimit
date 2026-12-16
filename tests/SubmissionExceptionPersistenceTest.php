<?php

namespace APP\plugins\generic\submissionsLimit\tests;

use APP\core\Application;
use APP\core\Request;
use APP\core\Services;
use APP\plugins\generic\submissionsLimit\SubmissionsLimitPlugin;
use APP\plugins\generic\submissionsLimit\classes\SubmissionException;
use APP\plugins\generic\submissionsLimit\classes\SubmissionExceptionService;
use APP\plugins\generic\submissionsLimit\classes\SubmissionLimitDAO;
use APP\publication\Publication;
use APP\submission\Submission;
use Illuminate\Database\MySqlConnection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\TestCase;
use PKP\plugins\Hook;
use PKP\security\Role;
use PKP\services\PKPSchemaService;
use PKP\user\User;

class SubmissionExceptionPersistenceTest extends TestCase
{
    private array $originalHooks;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalHooks = Hook::getHooks();
        Hook::clear('Schema::get::user');
        Hook::clear('Schema::get::before::user');

        // Authentication can load the user schema before generic plugins register.
        Services::get('schema')->get(PKPSchemaService::SCHEMA_USER, true);
    }

    protected function tearDown(): void
    {
        $hooks = &Hook::getHooks();
        $hooks = $this->originalHooks;
        Services::get('schema')->get(PKPSchemaService::SCHEMA_USER, true);
        parent::tearDown();
    }

    private function registerPlugin(): void
    {
        $plugin = $this->getMockBuilder(SubmissionsLimitPlugin::class)
            ->onlyMethods(['getEnabled', '_registerTemplateResource', 'addLocaleData'])
            ->getMock();
        $plugin->method('getEnabled')->willReturn(true);
        $this->assertTrue($plugin->register('generic', 'plugins/generic/submissionsLimit', 1));
    }

    public function testCachedUserSchemaAcceptsExceptionSettingsAfterRegistration(): void
    {
        $settings = [
            SubmissionException::REQUESTED_SUBMISSION => 123,
            SubmissionException::GRANTED_SUBMISSION => null,
            SubmissionException::TOKEN_HASH => hash('sha256', 'test-token'),
            SubmissionException::TOKEN_EXPIRES_AT => time() + 3600,
        ];
        $schemaService = Services::get('schema');
        $this->assertSame([], $schemaService->sanitize(PKPSchemaService::SCHEMA_USER, $settings));

        $this->registerPlugin();

        $this->assertSame($settings, $schemaService->sanitize(PKPSchemaService::SCHEMA_USER, $settings));
        foreach (array_keys($settings) as $name) {
            $this->assertNotContains($name, $schemaService->getFullProps(PKPSchemaService::SCHEMA_USER));
            $this->assertTrue($schemaService->get(PKPSchemaService::SCHEMA_USER)->properties->{$name}->writeDisabledInApi);
        }
    }

    public function testRequestAndGrantProduceUserSettingsWritesWithPreloadedSchema(): void
    {
        $this->registerPlugin();
        $user = new User();
        $user->setId(42);
        $user->setUsername('exception-author');
        $tokenHash = hash('sha256', 'test-token');
        $expiresAt = time() + 3600;
        $publication = new Publication();
        $publication->setId(12);
        $publication->setData('sectionId', 7);
        $submission = new Submission();
        $submission->setId(123);
        $submission->setData('contextId', 1);
        $submission->setData('currentPublicationId', $publication->getId());
        $submission->setData('publications', [$publication]);
        $submission->setData('submissionProgress', 'review');

        $dao = $this->getMockBuilder(SubmissionLimitDAO::class)
            ->onlyMethods(['withLockedUser'])
            ->getMock();
        $dao->method('withLockedUser')->willReturnCallback(fn ($userId, $callback) => $callback($user));

        // Exercise PKP's real user repository and DAO without connecting to a database.
        $originalDb = DB::getFacadeRoot();
        $connection = new MySqlConnection(function () {
            throw new \LogicException('Database access is disabled in this test.');
        });
        DB::swap($connection);
        try {
            $service = new SubmissionExceptionService($this->createMock(Request::class), $dao);
            $noEditorQueries = $connection->pretend(function () use ($service, $user, $submission) {
                $this->assertSame('noSectionEditors', $service->requestException($user, $submission, 'Test justification'));
            });
            $this->assertSame([], $this->getUserSettingsInsertBindings($noEditorQueries));
            $this->assertCount(2, $noEditorQueries);
            $editorQuery = $noEditorQueries[1];
            $this->assertStringContainsString('`ug`.`role_id` in (?, ?)', $editorQuery['query']);
            $this->assertStringContainsString('`ug`.`context_id` in (?)', $editorQuery['query']);
            $this->assertStringContainsString('`subeditor_submission_group`', $editorQuery['query']);
            $this->assertStringContainsString('`ssg`.`assoc_id` in (?)', $editorQuery['query']);
            $this->assertSame(
                [false, Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR, 1, Application::ASSOC_TYPE_SECTION, 7],
                $editorQuery['bindings']
            );

            $requestQueries = $connection->pretend(function () use ($dao, $user, $tokenHash, $expiresAt) {
                $dao->saveExceptionRequest($user, 123, $tokenHash, $expiresAt);
            });
            $this->assertContains(
                [42, '', SubmissionException::REQUESTED_SUBMISSION, 123],
                $this->getUserSettingsInsertBindings($requestQueries)
            );
            $this->assertContains(
                [42, '', SubmissionException::TOKEN_HASH, $tokenHash],
                $this->getUserSettingsInsertBindings($requestQueries)
            );
            $this->assertContains(
                [42, '', SubmissionException::TOKEN_EXPIRES_AT, $expiresAt],
                $this->getUserSettingsInsertBindings($requestQueries)
            );

            $user->setData(SubmissionException::REQUESTED_SUBMISSION, 123);
            $user->setData(SubmissionException::TOKEN_HASH, $tokenHash);
            $user->setData(SubmissionException::TOKEN_EXPIRES_AT, $expiresAt);
            $grantQueries = $connection->pretend(function () use ($dao, $user) {
                $dao->grantException($user, 123);
            });
            $this->assertContains(
                [42, '', SubmissionException::GRANTED_SUBMISSION, 123],
                $this->getUserSettingsInsertBindings($grantQueries)
            );
            $this->assertContains(
                [42, '', SubmissionException::TOKEN_HASH, $tokenHash],
                $this->getUserSettingsInsertBindings($grantQueries)
            );
            $this->assertContains(
                [42, '', SubmissionException::TOKEN_EXPIRES_AT, $expiresAt],
                $this->getUserSettingsInsertBindings($grantQueries)
            );
            $deletes = array_filter($grantQueries, fn ($query) => str_starts_with($query['query'], 'delete from `user_settings`'));
            $this->assertNotEmpty($deletes);
            $this->assertContains(SubmissionException::REQUESTED_SUBMISSION, array_values($deletes)[0]['bindings']);
        } finally {
            DB::swap($originalDb);
        }
    }

    public function testRejectionDeletesAllExceptionSettingsWithoutSavingARejection(): void
    {
        $this->registerPlugin();
        $user = new User();
        $user->setId(42);
        $user->setUsername('exception-author');
        $user->setData(SubmissionException::REQUESTED_SUBMISSION, 123);
        $user->setData(SubmissionException::TOKEN_HASH, hash('sha256', 'test-token'));
        $user->setData(SubmissionException::TOKEN_EXPIRES_AT, time() + 3600);

        $originalDb = DB::getFacadeRoot();
        $connection = new MySqlConnection(function () {
            throw new \LogicException('Database access is disabled in this test.');
        });
        DB::swap($connection);
        try {
            $queries = $connection->pretend(function () use ($user) {
                (new SubmissionLimitDAO())->rejectException($user);
            });
            $deletes = array_values(array_filter(
                $queries,
                fn ($query) => str_starts_with($query['query'], 'delete from `user_settings`')
            ));
            $this->assertNotEmpty($deletes);
            $this->assertContains(42, $deletes[0]['bindings']);
            $settings = [
                SubmissionException::REQUESTED_SUBMISSION,
                SubmissionException::GRANTED_SUBMISSION,
                SubmissionException::TOKEN_HASH,
                SubmissionException::TOKEN_EXPIRES_AT,
            ];
            foreach ($settings as $name) {
                $this->assertContains($name, $deletes[0]['bindings']);
            }
            foreach ($this->getUserSettingsInsertBindings($queries) as $bindings) {
                $this->assertNotContains($bindings[2], $settings);
            }
        } finally {
            DB::swap($originalDb);
        }
    }

    /** @dataProvider exceptionStates */
    public function testExpiredPendingRequestsNoLongerBlockAnotherRequest(string $state, ?int $expiresIn, ?int $expected): void
    {
        $settings = [(object) ['setting_name' => $state, 'setting_value' => '123']];
        if ($expiresIn !== null) {
            $settings[] = (object) [
                'setting_name' => SubmissionException::TOKEN_EXPIRES_AT,
                'setting_value' => (string) (time() + $expiresIn),
            ];
        }

        $originalDb = DB::getFacadeRoot();
        $connection = $this->getMockBuilder(MySqlConnection::class)
            ->setConstructorArgs([fn () => throw new \LogicException('Database access is disabled in this test.')])
            ->onlyMethods(['select'])
            ->getMock();
        $connection->expects($this->exactly($expected === null ? 1 : 2))
            ->method('select')->willReturnOnConsecutiveCalls($settings, [(object) ['submission_id' => '123']]);
        DB::swap($connection);
        try {
            $this->assertSame($expected, (new SubmissionLimitDAO())->getActiveExceptionSubmission(42));
        } finally {
            DB::swap($originalDb);
        }
    }

    public static function exceptionStates(): array
    {
        return [
            'pending with valid link' => [SubmissionException::REQUESTED_SUBMISSION, 3600, 123],
            'pending with expired link' => [SubmissionException::REQUESTED_SUBMISSION, -1, null],
            'pending with legacy link' => [SubmissionException::REQUESTED_SUBMISSION, null, null],
            'granted with expired link' => [SubmissionException::GRANTED_SUBMISSION, -1, 123],
        ];
    }

    private function getUserSettingsInsertBindings(array $queries): array
    {
        return array_values(array_map(
            fn ($query) => $query['bindings'],
            array_filter($queries, fn ($query) => str_starts_with($query['query'], 'insert into `user_settings`'))
        ));
    }
}
