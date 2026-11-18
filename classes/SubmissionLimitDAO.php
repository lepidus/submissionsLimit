<?php

namespace APP\plugins\generic\submissionsLimit\classes;

use PKP\db\DAO;
use Illuminate\Support\Facades\DB;
use PKP\user\User;

class SubmissionLimitDAO extends DAO
{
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
