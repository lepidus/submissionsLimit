<?php

namespace APP\plugins\generic\submissionsLimit\api\v1\submissionsLimit;

use PKP\handler\APIHandler;
use PKP\security\Role;
use APP\facades\Repo;
use PKP\security\authorization\ContextAccessPolicy;
use PKP\security\authorization\UserRolesRequiredPolicy;

class SubmissionsLimitHandler extends APIHandler
{
    public function __construct()
    {
        $this->_handlerPath = 'submissionsLimit';
        $roles = [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_AUTHOR];
        $this->_endpoints = [
            'PUT' => [
                [
                    'pattern' => $this->getEndpointPattern() . '/exception/{submissionId:\d+}',
                    'handler' => [$this, 'saveExceptionSubmissionForm'],
                    'roles' => $roles,
                ],
            ],
        ];

        parent::__construct();
    }

    public function authorize($request, &$args, $roleAssignments)
    {
        $this->addPolicy(new UserRolesRequiredPolicy($request), true);
        $this->addPolicy(new ContextAccessPolicy($request, $roleAssignments));

        return parent::authorize($request, $args, $roleAssignments);
    }

    public function saveExceptionSubmissionForm($slimRequest, $response, $args)
    {
        $params = $slimRequest->getParsedBody();

        error_log('Bateu lá');

        return $response->withStatus(200);
    }
}
