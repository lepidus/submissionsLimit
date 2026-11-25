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
            'GET' => [
                [
                    'pattern' => $this->getEndpointPattern() . '/exception/{submissionId:\d+}/grant/{userId:\d+}/{token:[a-f0-9]{64}}',
                    'handler' => [$this, 'grantSubmissionException'],
                    'roles' => [Role::ROLE_ID_MANAGER],
                ],
                [
                    'pattern' => $this->getEndpointPattern() . '/exception/{submissionId:\d+}/reject/{userId:\d+}/{token:[a-f0-9]{64}}',
                    'handler' => [$this, 'rejectSubmissionException'],
                    'roles' => [Role::ROLE_ID_MANAGER],
                ],
            ],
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
        if ($request->getRequestedOp() === 'saveExceptionSubmissionForm') {
            $this->addPolicy(new SubmissionAuthorPolicy($request));
        }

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

        $status = ['invalidSubmission' => 400, 'activeRequest' => 409][$result] ?? 200;
        if ($status !== 200) {
            return $response->withStatus($status)->withJsonError('plugins.generic.submissionsLimit.exception.' . $result);
        }
        return $response->withJson(['message' => __('plugins.generic.submissionsLimit.exception.' . $result)], 200);
    }

    public function grantSubmissionException($slimRequest, $response, $args)
    {
        return $this->decideSubmissionException($response, $args, false);
    }

    public function rejectSubmissionException($slimRequest, $response, $args)
    {
        return $this->decideSubmissionException($response, $args, true);
    }

    private function decideSubmissionException($response, $args, bool $reject)
    {
        $request = $this->getRequest();
        if ($this->getApiToken() || $request->getSession()->getUserId() != $request->getUser()->getId()) {
            return $response->withStatus(403)->withJsonError('api.403.unauthorized');
        }

        $submission = $this->getAuthorizedContextObject(Application::ASSOC_TYPE_SUBMISSION);
        $service = new SubmissionExceptionService($request);
        try {
            $result = $reject
                ? $service->rejectException($args['userId'], $submission, $args['token'])
                : $service->grantException($args['userId'], $submission, $args['token']);
        } catch (Throwable $exception) {
            error_log('SubmissionsLimit: failed to decide a submission exception: ' . $exception->getMessage());
            return $response->withStatus(500)->withJsonError('plugins.generic.submissionsLimit.exception.decisionFailed');
        }
        if ($result === 'invalidLink') {
            return $response->withStatus(400)->withJsonError('plugins.generic.submissionsLimit.exception.invalidLink');
        }

        $message = __('plugins.generic.submissionsLimit.exception.' . $result);
        $response->getBody()->write(
            '<!doctype html><html><head><meta charset="utf-8"><title>'
            . htmlspecialchars(__('plugins.generic.submissionsLimit.displayName'), ENT_QUOTES, 'UTF-8')
            . '</title></head><body><p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p></body></html>'
        );
        return $response
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('Referrer-Policy', 'no-referrer')
            ->withStatus(200);
    }
}
