<?php

namespace APP\plugins\generic\submissionsLimit\api\v1\submissionsLimit;

use PKP\handler\APIHandler;
use PKP\security\Role;
use APP\core\Application;
use APP\plugins\generic\submissionsLimit\classes\SubmissionExceptionService;
use PKP\security\authorization\ContextAccessPolicy;
use PKP\security\authorization\SubmissionAccessPolicy;
use PKP\security\authorization\internal\SubmissionAuthorPolicy;
use PKP\security\authorization\UserRolesRequiredPolicy;
use PKP\validation\ValidatorFactory;
use Throwable;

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
        $this->addPolicy(new SubmissionAccessPolicy($request, $args, $roleAssignments));
        $this->addPolicy(new SubmissionAuthorPolicy($request));

        return parent::authorize($request, $args, $roleAssignments);
    }

    public function saveExceptionSubmissionForm($slimRequest, $response, $args)
    {
        $params = $slimRequest->getParsedBody();
        if (empty($params['exceptionRequested'])) {
            return $response->withJson([], 200);
        }

        $validator = ValidatorFactory::make(
            $params,
            ['exceptionJustification' => ['required', 'string']],
            ['exceptionJustification.required' => __('plugins.generic.submissionsLimit.exception.justificationRequired')]
        );
        if ($validator->fails()) {
            return $response->withJson($validator->errors()->getMessages(), 400);
        }

        $request = $this->getRequest();
        $submission = $this->getAuthorizedContextObject(Application::ASSOC_TYPE_SUBMISSION);
        $service = new SubmissionExceptionService($request);

        try {
            $result = $service->requestException($request->getUser(), $submission, $params['exceptionJustification']);
        } catch (Throwable $exception) {
            error_log('SubmissionsLimit: failed to request a submission exception: ' . $exception->getMessage());
            return $response->withStatus(500)->withJsonError('plugins.generic.submissionsLimit.exception.sendFailed');
        }

        $status = ['invalidSubmission' => 400, 'activeRequest' => 409, 'noSectionEditors' => 409][$result] ?? 200;
        if ($status !== 200) {
            return $response->withStatus($status)->withJsonError('plugins.generic.submissionsLimit.exception.' . $result);
        }
        return $response->withJson(['message' => __('plugins.generic.submissionsLimit.exception.' . $result)], 200);
    }
}
