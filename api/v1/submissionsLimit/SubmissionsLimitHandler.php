<?php

namespace APP\plugins\generic\submissionsLimit\api\v1\submissionsLimit;

use PKP\handler\APIHandler;
use PKP\security\Role;
use APP\core\Application;
use APP\plugins\generic\submissionsLimit\SubmissionsLimitPlugin;
use APP\plugins\generic\submissionsLimit\classes\SubmissionExceptionService;
use APP\submission\Submission;
use APP\template\TemplateManager;
use PKP\facades\Locale;
use PKP\security\authorization\ContextAccessPolicy;
use PKP\security\authorization\SubmissionAccessPolicy;
use PKP\security\authorization\internal\SubmissionAuthorPolicy;
use PKP\security\authorization\UserRolesRequiredPolicy;
use PKP\validation\ValidatorFactory;
use Throwable;

class SubmissionsLimitHandler extends APIHandler
{
    public function __construct(private SubmissionsLimitPlugin $plugin)
    {
        $this->_handlerPath = 'submissionsLimit';
        $roles = [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_AUTHOR];
        $this->_endpoints = [
            'GET' => [
                [
                    'pattern' => $this->getEndpointPattern() . '/exception/{submissionId:\d+}/{decision:grant|reject}/{userId:\d+}/{token:[a-f0-9]{64}}',
                    'handler' => [$this, 'showDecisionConfirmation'],
                    'roles' => [Role::ROLE_ID_MANAGER],
                ],
            ],
            'POST' => [
                [
                    'pattern' => $this->getEndpointPattern() . '/exception/{submissionId:\d+}/decision',
                    'handler' => [$this, 'decideSubmissionException'],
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

    public function showDecisionConfirmation($slimRequest, $response, $args)
    {
        $response = $response->withHeader('Cache-Control', 'no-store')->withHeader('Referrer-Policy', 'no-referrer');
        if (!$this->hasAuthenticatedSession()) {
            return $response->withStatus(403)->withJsonError('api.403.unauthorized');
        }

        $submission = $this->getAuthorizedContextObject(Application::ASSOC_TYPE_SUBMISSION);
        $service = new SubmissionExceptionService($this->getRequest());
        $result = $service->getDecisionStatus($args['userId'], $submission, $args['token']);
        if ($result === 'pending') {
            return $this->renderDecisionConfirmation($response, $submission, $args);
        }

        return $this->renderDecisionPage(
            $response,
            __('plugins.generic.submissionsLimit.exception.' . $result),
            $result === 'invalidLink' ? 400 : 200
        );
    }

    public function decideSubmissionException($slimRequest, $response, $args)
    {
        $response = $response->withHeader('Cache-Control', 'no-store');
        if (!$this->hasAuthenticatedSession()) {
            return $response->withStatus(403)->withJsonError('api.403.unauthorized');
        }

        $params = (array) $slimRequest->getParsedBody();
        $validator = ValidatorFactory::make($params, [
            'decision' => ['required', 'string', 'in:grant,reject'],
            'userId' => ['required', 'integer', 'min:1'],
            'token' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
        ]);
        if ($validator->fails()) {
            return $response->withStatus(400)->withJsonError('plugins.generic.submissionsLimit.exception.invalidLink');
        }

        $submission = $this->getAuthorizedContextObject(Application::ASSOC_TYPE_SUBMISSION);
        $service = new SubmissionExceptionService($this->getRequest());
        try {
            $result = $params['decision'] === 'reject'
                ? $service->rejectException($params['userId'], $submission, $params['token'])
                : $service->grantException($params['userId'], $submission, $params['token']);
        } catch (Throwable $exception) {
            error_log('SubmissionsLimit: failed to decide a submission exception: ' . $exception->getMessage());
            return $response->withStatus(500)->withJsonError('plugins.generic.submissionsLimit.exception.decisionFailed');
        }
        if ($result === 'invalidLink') {
            return $response->withStatus(400)->withJsonError('plugins.generic.submissionsLimit.exception.invalidLink');
        }

        return $response->withJson(['message' => __('plugins.generic.submissionsLimit.exception.' . $result)], 200);
    }

    private function hasAuthenticatedSession(): bool
    {
        $request = $this->getRequest();
        $user = $request->getUser();
        return !$this->getApiToken() && $user && (int) $request->getSession()->getUserId() === (int) $user->getId();
    }

    private function renderDecisionConfirmation($response, Submission $submission, array $args)
    {
        $request = $this->getRequest();
        $url = $request->getDispatcher()->url(
            $request,
            Application::ROUTE_API,
            $request->getContext()->getPath(),
            'submissionsLimit/exception/' . $submission->getId() . '/decision'
        );
        $message = __('plugins.generic.submissionsLimit.exception.confirm.' . $args['decision'], [
            'submissionTitle' => $submission->getCurrentPublication()?->getLocalizedFullTitle() ?? '',
        ]);
        $nonce = bin2hex(random_bytes(16));

        return $this->renderDecisionPage(
            $response->withHeader('Content-Security-Policy', "default-src 'none'; script-src 'nonce-{$nonce}'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'"),
            $message,
            200,
            [
                'action' => $url,
                'csrfToken' => $request->getSession()->getCSRFToken(),
                'decision' => $args['decision'],
                'userId' => $args['userId'],
                'token' => $args['token'],
                'nonce' => $nonce,
            ]
        );
    }

    private function renderDecisionPage($response, string $message, int $status, ?array $confirmation = null)
    {
        $templateMgr = TemplateManager::getManager($this->getRequest());
        $data = $templateMgr->createData();
        $data->assign([
            'decisionLocale' => str_replace('_', '-', Locale::getLocale()),
            'decisionMessage' => $message,
            'decisionConfirmation' => $confirmation,
        ]);
        $response->getBody()->write($templateMgr->fetch($this->plugin->getTemplateResource('exceptionDecision.tpl'), null, null, $data));

        return $response
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withStatus($status);
    }
}
