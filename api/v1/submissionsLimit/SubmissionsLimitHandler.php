<?php

namespace APP\plugins\generic\submissionsLimit\api\v1\submissionsLimit;

use PKP\handler\APIHandler;
use PKP\security\Role;
use APP\facades\Repo;
use APP\core\Application;
use APP\plugins\generic\submissionsLimit\classes\SubmissionException;
use APP\plugins\generic\submissionsLimit\classes\mail\mailables\SubmissionExceptionRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PKP\security\authorization\ContextAccessPolicy;
use PKP\security\authorization\SubmissionAccessPolicy;
use PKP\security\authorization\UserRolesRequiredPolicy;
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

        return parent::authorize($request, $args, $roleAssignments);
    }

    public function saveExceptionSubmissionForm($slimRequest, $response, $args)
    {
        $request = $this->getRequest();
        $context = $request->getContext();
        $user = $request->getUser();
        if (!$context || !$user) {
            return $response->withStatus(403)->withJsonError('api.403.unauthorized');
        }

        $submission = Repo::submission()->get((int) $args['submissionId'], $context->getId());
        if (!$submission) {
            return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
        }
        $stages = Repo::user()->getAccessibleWorkflowStages($user->getId(), $context->getId(), $submission);
        if (!array_filter($stages, fn ($roles) => in_array(Role::ROLE_ID_AUTHOR, $roles))) {
            return $response->withStatus(403)->withJsonError('api.403.unauthorized');
        }
        if (!$submission->getData('submissionProgress')) {
            return $response->withStatus(400)->withJsonError('plugins.generic.submissionsLimit.exception.invalidSubmission');
        }

        $params = (array) $slimRequest->getParsedBody();
        $exceptionRequested = $params['exceptionRequested'] ?? '0';
        if (in_array($exceptionRequested, ['0', 0, false], true)) {
            return $response->withJson([], 200);
        }
        if (!in_array($exceptionRequested, ['1', 1, true], true)) {
            return $response->withStatus(400)->withJsonError('plugins.generic.submissionsLimit.exception.invalidRequest');
        }
        $justification = $params['exceptionJustification'] ?? null;
        if (!is_string($justification) || trim($justification) === '') {
            return $response->withJson([
                'exceptionJustification' => [__('plugins.generic.submissionsLimit.exception.justificationRequired')],
            ], 400);
        }

        try {
            return DB::transaction(function () use ($request, $context, $user, $submission, $justification, $response) {
                // Serialize requests and approvals for this author, including concurrent requests for different drafts.
                DB::table('users')->where('user_id', $user->getId())->lockForUpdate()->first();
                $author = Repo::user()->get($user->getId());
                if (!$author) {
                    return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
                }
                $activeSubmission = SubmissionException::getActiveSubmission($author);
                if ($activeSubmission) {
                    if ((int) $activeSubmission->getId() !== (int) $submission->getId()) {
                        return $response->withStatus(409)->withJsonError('plugins.generic.submissionsLimit.exception.activeRequest');
                    }
                    return $response->withJson(['message' => __('plugins.generic.submissionsLimit.exception.'
                        . (SubmissionException::isGranted($author, $submission) ? 'granted' : 'pending'))], 200);
                }

                $managers = Repo::user()->getCollector()
                    ->filterByContextIds([$context->getId()])
                    ->filterByRoleIds([Role::ROLE_ID_MANAGER])
                    ->getMany();
                if ($managers->isEmpty()) {
                    return $response->withStatus(400)->withJsonError('plugins.generic.submissionsLimit.exception.noManagers');
                }

                $token = bin2hex(random_bytes(32));
                Repo::user()->edit($author, [
                    SubmissionException::REQUESTED_SUBMISSION => (int) $submission->getId(),
                    SubmissionException::GRANTED_SUBMISSION => null,
                    SubmissionException::TOKEN_HASH => hash('sha256', $token),
                ]);
                $grantUrl = $request->getDispatcher()->url(
                    $request,
                    Application::ROUTE_API,
                    $context->getPath(),
                    'submissionsLimit/exception/' . $submission->getId() . '/grant/' . $author->getId() . '/' . $token
                );
                $escape = fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
                $emailTemplate = Repo::emailTemplate()->getByKey(
                    $context->getId(),
                    SubmissionExceptionRequest::getEmailTemplateKey()
                );
                $email = new SubmissionExceptionRequest();
                $email->from($context->getData('contactEmail'), $context->getData('contactName'))
                    ->to($managers->map(fn ($manager) => [
                        'email' => $manager->getEmail(),
                        'name' => $manager->getFullName(),
                    ])->values()->all())
                    ->subject($emailTemplate?->getLocalizedData('subject') ?? __('emails.submissionLimitExceptionRequest.subject'))
                    ->body($emailTemplate?->getLocalizedData('body') ?? __('emails.submissionLimitExceptionRequest.body'))
                    ->addData([
                        'authorName' => $escape($author->getFullName()),
                        'submissionTitle' => $escape($submission->getCurrentPublication()->getLocalizedFullTitle()),
                        'justification' => nl2br($escape($justification)),
                        'grantUrl' => $escape($grantUrl),
                    ]);
                Mail::send($email);

                return $response->withJson(['message' => __('plugins.generic.submissionsLimit.exception.pending')], 200);
            });
        } catch (Throwable $exception) {
            error_log('SubmissionsLimit: failed to request a submission exception: ' . $exception->getMessage());
            return $response->withStatus(500)->withJsonError('plugins.generic.submissionsLimit.exception.sendFailed');
        }
    }

    public function grantSubmissionException($slimRequest, $response, $args)
    {
        $request = $this->getRequest();
        $context = $request->getContext();
        $manager = $request->getUser();
        if (!$context || !$manager || $this->getApiToken()
            || (int) $request->getSession()->getUserId() !== (int) $manager->getId()
            || !$manager->hasRole(Role::ROLE_ID_MANAGER, $context->getId())) {
            return $response->withStatus(403)->withJsonError('api.403.unauthorized');
        }

        return DB::transaction(function () use ($context, $args, $response) {
            DB::table('users')->where('user_id', (int) $args['userId'])->lockForUpdate()->first();
            $author = Repo::user()->get((int) $args['userId']);
            $submission = Repo::submission()->get((int) $args['submissionId'], $context->getId());
            $token = $args['token'] ?? '';
            if (!$author || !$submission || !is_string($token)
                || !hash_equals((string) $author->getData(SubmissionException::TOKEN_HASH), hash('sha256', $token))) {
                return $response->withStatus(400)->withJsonError('plugins.generic.submissionsLimit.exception.invalidLink');
            }

            if ((int) $author->getData(SubmissionException::GRANTED_SUBMISSION) === (int) $submission->getId()) {
                $message = __('plugins.generic.submissionsLimit.exception.alreadyGranted');
            } else {
                if ((int) $author->getData(SubmissionException::REQUESTED_SUBMISSION) !== (int) $submission->getId()
                    || !$submission->getData('submissionProgress')) {
                    return $response->withStatus(400)->withJsonError('plugins.generic.submissionsLimit.exception.invalidLink');
                }
                Repo::user()->edit($author, [
                    SubmissionException::REQUESTED_SUBMISSION => null,
                    SubmissionException::GRANTED_SUBMISSION => (int) $submission->getId(),
                ]);
                $message = __('plugins.generic.submissionsLimit.exception.granted');
            }

            $response->getBody()->write('<!doctype html><html><head><meta charset="utf-8"><title>'
                . htmlspecialchars(__('plugins.generic.submissionsLimit.displayName'), ENT_QUOTES, 'UTF-8')
                . '</title></head><body><p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p></body></html>');
            return $response->withHeader('Content-Type', 'text/html; charset=utf-8')
                ->withHeader('Cache-Control', 'no-store')->withHeader('Referrer-Policy', 'no-referrer')->withStatus(200);
        });
    }
}
