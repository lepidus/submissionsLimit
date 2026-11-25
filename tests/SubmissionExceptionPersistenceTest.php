<?php

namespace APP\plugins\generic\submissionsLimit\tests;

use APP\core\Services;
use APP\plugins\generic\submissionsLimit\SubmissionsLimitPlugin;
use APP\plugins\generic\submissionsLimit\classes\SubmissionException;
use APP\plugins\generic\submissionsLimit\classes\SubmissionLimitDAO;
use Illuminate\Database\MySqlConnection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\TestCase;
use PKP\plugins\Hook;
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
        $dao = new SubmissionLimitDAO();

        // Exercise PKP's real user repository and DAO without connecting to a database.
        $originalDb = DB::getFacadeRoot();
        $connection = new MySqlConnection(function () {
            throw new \LogicException('Database access is disabled in this test.');
        });
        DB::swap($connection);
        try {
            $requestQueries = $connection->pretend(function () use ($dao, $user, $tokenHash) {
                $dao->saveExceptionRequest($user, 123, $tokenHash);
            });
            $this->assertContains(
                [42, '', SubmissionException::REQUESTED_SUBMISSION, 123],
                $this->getUserSettingsInsertBindings($requestQueries)
            );
            $this->assertContains(
                [42, '', SubmissionException::TOKEN_HASH, $tokenHash],
                $this->getUserSettingsInsertBindings($requestQueries)
            );

            $user->setData(SubmissionException::REQUESTED_SUBMISSION, 123);
            $user->setData(SubmissionException::TOKEN_HASH, $tokenHash);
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
            foreach ([SubmissionException::REQUESTED_SUBMISSION, SubmissionException::GRANTED_SUBMISSION, SubmissionException::TOKEN_HASH] as $name) {
                $this->assertContains($name, $deletes[0]['bindings']);
            }
            foreach ($this->getUserSettingsInsertBindings($queries) as $bindings) {
                $this->assertNotContains($bindings[2], [
                    SubmissionException::REQUESTED_SUBMISSION,
                    SubmissionException::GRANTED_SUBMISSION,
                    SubmissionException::TOKEN_HASH,
                ]);
            }
        } finally {
            DB::swap($originalDb);
        }
    }

    private function getUserSettingsInsertBindings(array $queries): array
    {
        return array_values(array_map(
            fn ($query) => $query['bindings'],
            array_filter($queries, fn ($query) => str_starts_with($query['query'], 'insert into `user_settings`'))
        ));
    }
}
