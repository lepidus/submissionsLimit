<?php

namespace APP\plugins\generic\submissionsLimit\classes;

use APP\facades\Repo;
use APP\submission\Submission;
use PKP\db\DAO;
use PKP\security\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use PKP\user\Collector;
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

    public function getActiveExceptionSubmission(int $userId): ?int
    {
        $settings = DB::table('user_settings')
            ->where('user_id', $userId)
            ->where('locale', '')
            ->whereIn('setting_name', [
                SubmissionException::REQUESTED_SUBMISSION,
                SubmissionException::GRANTED_SUBMISSION,
                SubmissionException::TOKEN_EXPIRES_AT,
            ])
            ->pluck('setting_value', 'setting_name');

        $submissionId = $settings->get(SubmissionException::GRANTED_SUBMISSION);
        $expiresAt = (int) $settings->get(SubmissionException::TOKEN_EXPIRES_AT);
        if (!$submissionId && SubmissionException::isDecisionTokenCurrent($expiresAt)) {
            $submissionId = $settings->get(SubmissionException::REQUESTED_SUBMISSION);
        }
        if (!$submissionId) {
            return null;
        }

        $activeSubmissionId = DB::table('submissions')
            ->where('submission_id', (int) $submissionId)
            ->where('submission_progress', '<>', '')
            ->value('submission_id');

        return $activeSubmissionId === null ? null : (int) $activeSubmissionId;
    }

    public function saveExceptionRequest(User $user, int $submissionId, string $tokenHash, int $expiresAt): void
    {
        Repo::user()->edit($user, [
            SubmissionException::REQUESTED_SUBMISSION => $submissionId,
            SubmissionException::GRANTED_SUBMISSION => null,
            SubmissionException::TOKEN_HASH => $tokenHash,
            SubmissionException::TOKEN_EXPIRES_AT => $expiresAt,
        ]);
    }

    public function grantException(User $user, int $submissionId): void
    {
        Repo::user()->edit($user, [
            SubmissionException::REQUESTED_SUBMISSION => null,
            SubmissionException::GRANTED_SUBMISSION => $submissionId,
        ]);
    }

    public function rejectException(User $user): void
    {
        $this->clearExceptionRequestsForUser($user->getId());
    }

    public function clearExceptionRequestsForSubmission(int $submissionId): void
    {
        $userId = DB::table('user_settings')
            ->where('locale', '')
            ->whereIn('setting_name', [
                SubmissionException::REQUESTED_SUBMISSION,
                SubmissionException::GRANTED_SUBMISSION,
            ])
            ->where('setting_value', (string) $submissionId)
            ->value('user_id');
        if ($userId === null) {
            return;
        }

        $this->clearExceptionRequestsForUser((int) $userId);
    }

    private function clearExceptionRequestsForUser(int $userId): void
    {
        DB::table('user_settings')
            ->where('user_id', $userId)
            ->where('locale', '')
            ->whereIn('setting_name', [
                SubmissionException::REQUESTED_SUBMISSION,
                SubmissionException::GRANTED_SUBMISSION,
                SubmissionException::TOKEN_HASH,
                SubmissionException::TOKEN_EXPIRES_AT,
            ])
            ->delete();
    }

    /** @return array<int, User> Editors keyed by user ID. */
    public function getSectionEditors(Submission $submission): array
    {
        $sectionId = $submission->getSectionId();
        if (!$sectionId) {
            return [];
        }

        return Repo::user()->getCollector()
            ->filterByContextIds([$submission->getContextId()])
            ->filterByRoleIds([Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR])
            ->filterByStatus(Collector::STATUS_ACTIVE)
            ->assignedToSectionIds([$sectionId])
            ->getMany()
            ->toArray();
    }

    public function getUserAuthorships(int $contextId, User $user): array
    {
        $email = trim((string) $user->getEmail());
        $orcid = trim((string) $user->getOrcid());

        if ($email === '' && $orcid === '') {
            return [];
        }

        $rows = DB::table('authors AS a')
            ->join('submissions AS s', 's.current_publication_id', '=', 'a.publication_id')
            ->whereNotNull('s.date_submitted')
            ->where('s.context_id', '=', $contextId)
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
