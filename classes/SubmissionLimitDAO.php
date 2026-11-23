<?php

namespace APP\plugins\generic\submissionsLimit\classes;

use APP\facades\Repo;
use APP\submission\Submission;
use APP\plugins\generic\submissionsLimit\classes\mail\mailables\SubmissionExceptionRequest;
use PKP\db\DAO;
use PKP\emailTemplate\EmailTemplate;
use PKP\security\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use PKP\user\User;

class SubmissionLimitDAO extends DAO
{
    public function withLockedUser(int $userId, callable $callback)
    {
        return DB::transaction(function () use ($userId, $callback) {
            DB::table('users')->where('user_id', $userId)->lockForUpdate()->first();
            return $callback(Repo::user()->get($userId));
        });
    }

    public function getActiveExceptionSubmission(User $user): ?Submission
    {
        $submissionId = $user->getData(SubmissionException::REQUESTED_SUBMISSION)
            ?: $user->getData(SubmissionException::GRANTED_SUBMISSION);
        if (!$submissionId) {
            return null;
        }

        $submission = Repo::submission()->get($submissionId);
        return $submission && $submission->getData('submissionProgress') ? $submission : null;
    }

    public function saveExceptionRequest(User $user, int $submissionId, string $tokenHash): void
    {
        Repo::user()->edit($user, [
            SubmissionException::REQUESTED_SUBMISSION => $submissionId,
            SubmissionException::GRANTED_SUBMISSION => null,
            SubmissionException::TOKEN_HASH => $tokenHash,
        ]);
    }

    public function grantException(User $user, int $submissionId): void
    {
        Repo::user()->edit($user, [
            SubmissionException::REQUESTED_SUBMISSION => null,
            SubmissionException::GRANTED_SUBMISSION => $submissionId,
        ]);
    }

    public function getContextManagers(int $contextId): LazyCollection
    {
        return Repo::user()->getCollector()
            ->filterByContextIds([$contextId])
            ->filterByRoleIds([Role::ROLE_ID_MANAGER])
            ->getMany();
    }

    public function getExceptionEmailTemplate(int $contextId): ?EmailTemplate
    {
        return Repo::emailTemplate()->getByKey($contextId, SubmissionExceptionRequest::getEmailTemplateKey());
    }

    public function getUserAuthorships(User $user): array
    {
        $email = trim((string) $user->getEmail());
        $orcid = trim((string) $user->getOrcid());

        if ($email === '' && $orcid === '') {
            return [];
        }

        $rows = DB::table('authors AS a')
            ->join('submissions AS s', 's.current_publication_id', '=', 'a.publication_id')
            ->whereNotNull('s.date_submitted')
            ->where('s.submission_progress', '=', '')
            ->where(function ($query) use ($email, $orcid) {
                if ($email !== '') {
                    $query->where('a.email', $email);
                }

                if ($orcid !== '') {
                    $query->orWhereExists(function ($orcidQuery) use ($orcid) {
                        $orcidQuery->selectRaw('1')
                            ->from('author_settings AS ast')
                            ->whereColumn('ast.author_id', 'a.author_id')
                            ->where('ast.setting_name', 'orcid')
                            ->where('ast.setting_value', $orcid);
                    });
                }
            })
            ->select('s.submission_id', 's.date_submitted')
            ->selectSub(function ($authorCountQuery) {
                $authorCountQuery->from('authors AS coauthors')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('coauthors.publication_id', 'a.publication_id');
            }, 'author_count')
            ->orderBy('s.date_submitted', 'desc')
            ->orderBy('a.author_id')
            ->get();

        $authorships = [];
        foreach ($rows as $row) {
            $type = (int) $row->author_count === 1
                ? Authorship::TYPE_SINGLE
                : Authorship::TYPE_COAUTHOR;

            $authorships[] = new Authorship(
                $row->submission_id,
                $row->date_submitted,
                $type
            );
        }

        return $authorships;
    }
}
