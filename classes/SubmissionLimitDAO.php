<?php

namespace APP\plugins\generic\submissionsLimit\classes;

use PKP\db\DAO;
use Illuminate\Support\Facades\DB;
use PKP\user\User;

class SubmissionLimitDAO extends DAO
{
    public function getUserAuthorships(User $user): array
    {
        return [];
    }
}
