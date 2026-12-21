<?php

namespace APP\plugins\generic\submissionsLimit\pages;

use APP\core\Application;
use APP\core\Request;
use APP\handler\Handler;
use APP\plugins\generic\submissionsLimit\SubmissionsLimitPlugin;
use APP\plugins\generic\submissionsLimit\classes\SubmissionExceptionService;
use APP\plugins\generic\submissionsLimit\classes\SubmissionLimitDAO;
use APP\template\TemplateManager;
use PKP\security\Role;
use PKP\security\authorization\ContextAccessPolicy;
use PKP\security\authorization\internal\SubmissionRequiredPolicy;
use PKP\validation\ValidatorFactory;
use Throwable;

class ExceptionDecisionPageHandler extends Handler
{
    public function __construct(private SubmissionsLimitPlugin $plugin)
    {
        parent::__construct();
        $this->addRoleAssignment([Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR], 'decision');
    }

    public function authorize($request, &$args, $roleAssignments)
    {
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');

        $user = $request->getUser();
        if (!$user || (int) $request->getSession()->getUserId() !== (int) $user->getId()) {
            $request->redirect(null, 'login');
            return false;
        }

        $this->addPolicy(new ContextAccessPolicy($request, $roleAssignments));
        $this->addPolicy(new SubmissionRequiredPolicy($request, $args, null));

        if (!parent::authorize($request, $args, $roleAssignments)) {
            return false;
        }

        // Keep links sent to context managers before section-based routing usable.
        $roles = $this->getAuthorizedContextObject(Application::ASSOC_TYPE_USER_ROLES);
        if (in_array(Role::ROLE_ID_MANAGER, $roles)) {
            return true;
        }

        $submission = $this->getAuthorizedContextObject(Application::ASSOC_TYPE_SUBMISSION);
        $editors = (new SubmissionLimitDAO())->getSectionEditors($submission);
        return isset($editors[$user->getId()]);
    }

    public function decision(array $args, Request $request): void
    {
        $isPost = $request->isPost();
        if (!$request->isGet() && !$isPost) {
            header('Allow: GET, POST');
            http_response_code(405);
            return;
        }

        if ($isPost) {
            $csrfToken = $_POST['csrfToken'] ?? null;
            if (!is_string($csrfToken) || !hash_equals($request->getSession()->getCSRFToken(), $csrfToken)) {
                $this->render($request, __('form.csrfInvalid'), 403);
                return;
            }
        }

        $params = $isPost ? $_POST : [
            'decision' => $args[1] ?? null,
            'userId' => $args[2] ?? null,
            'token' => $args[3] ?? null,
        ];
        $validator = ValidatorFactory::make($params, [
            'decision' => ['required', 'string', 'in:grant,reject'],
            'userId' => ['required', 'integer', 'min:1'],
            'token' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
        ]);
        if ($validator->fails()) {
            $this->render($request, __('plugins.generic.submissionsLimit.exception.invalidLink'), 400);
            return;
        }

        $submission = $this->getAuthorizedContextObject(Application::ASSOC_TYPE_SUBMISSION);
        $service = new SubmissionExceptionService($request);
        $userId = (int) $params['userId'];
        $token = $params['token'];
        $decision = $params['decision'];
        $invalidRejectionJustification = $isPost && $decision === 'reject'
            && ValidatorFactory::make($params, [
                'rejectionJustification' => ['required', 'string'],
            ])->fails();

        try {
            if ($isPost && !$invalidRejectionJustification) {
                $result = $decision === 'reject'
                    ? $service->rejectException($userId, $submission, $token, $params['rejectionJustification'])
                    : $service->grantException($userId, $submission, $token);
            } else {
                $result = $service->getDecisionStatus($userId, $submission, $token);
            }
        } catch (Throwable $exception) {
            error_log('SubmissionsLimit: failed to process a submission exception decision: ' . $exception->getMessage());
            $this->render($request, __('plugins.generic.submissionsLimit.exception.decisionFailed'), 500);
            return;
        }

        if ($result === 'pending') {
            $this->render(
                $request,
                __('plugins.generic.submissionsLimit.exception.confirm.' . $decision, [
                    'submissionTitle' => $submission->getCurrentPublication()?->getLocalizedFullTitle() ?? '',
                ]),
                $invalidRejectionJustification ? 400 : 200,
                [
                    'action' => $request->url(null, SubmissionsLimitPlugin::DECISION_PAGE, 'decision', [$submission->getId()]),
                    'decision' => $decision,
                    'userId' => $userId,
                    'token' => $token,
                    'invalidRejectionJustification' => $invalidRejectionJustification,
                ]
            );
            return;
        }

        $this->render($request, __('plugins.generic.submissionsLimit.exception.' . $result), $result === 'invalidLink' ? 400 : 200);
    }

    private function render(Request $request, string $message, int $status, ?array $confirmation = null): void
    {
        $contentSecurityPolicy = implode('; ', [
            "default-src 'none'",
            "style-src 'self' 'unsafe-inline' https://maxcdn.bootstrapcdn.com/bootstrap/ https://stackpath.bootstrapcdn.com/bootstrap/",
            "img-src 'self' data:",
            "font-src 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
            "base-uri 'none'",
        ]);
        header('Content-Security-Policy: ' . $contentSecurityPolicy);
        http_response_code($status);

        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->setCacheability('no-store');
        $templateMgr->assign([
            'decisionMessage' => $message,
            'decisionConfirmation' => $confirmation,
        ]);
        $templateMgr->display($this->plugin->getTemplateResource('exceptionDecision.tpl'));
    }
}
