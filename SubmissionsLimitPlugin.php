<?php

/**
 * @file plugins/generic/subimssionsLimit/SubmissionsLimitPlugin.php
 *
 * @class SubmissionsLimitPlugin
 * @ingroup plugins_generic_submissionsLimit
 *
 * @brief Plugin class for the Submissions Limit plugin.
 */

namespace APP\plugins\generic\submissionsLimit;

use PKP\plugins\GenericPlugin;
use APP\core\Application;
use APP\facades\Repo;
use PKP\plugins\Hook;
use PKP\services\PKPSchemaService;
use PKP\observers\events\SubmissionSubmitted;
use Illuminate\Support\Facades\Event;
use APP\pages\submission\SubmissionHandler;
use APP\plugins\generic\submissionsLimit\classes\Authorship;
use APP\plugins\generic\submissionsLimit\classes\settings\Actions;
use APP\plugins\generic\submissionsLimit\classes\settings\Manage;
use APP\plugins\generic\submissionsLimit\classes\SubmissionLimitChecker;
use APP\plugins\generic\submissionsLimit\classes\SubmissionException;
use APP\plugins\generic\submissionsLimit\classes\SubmissionLimitDAO;
use APP\plugins\generic\submissionsLimit\classes\mail\mailables\SubmissionExceptionRequest;
use APP\core\Services;
use APP\plugins\generic\submissionsLimit\api\v1\submissionsLimit\SubmissionsLimitHandler;
use APP\plugins\generic\submissionsLimit\classes\components\forms\ExceptionSubmissionRequestForm;
use APP\plugins\generic\submissionsLimit\pages\ExceptionDecisionPageHandler;

class SubmissionsLimitPlugin extends GenericPlugin
{
    public const DECISION_PAGE = 'submissionsLimit';

    public function register($category, $path, $mainContextId = null)
    {
        $success = parent::register($category, $path, $mainContextId);

        if (Application::isUnderMaintenance()) {
            return true;
        }

        if ($success && $this->getEnabled($mainContextId)) {
            Hook::add('Schema::get::user', [$this, 'addUserExceptionSchema']);
            // Authentication may have cached the user schema before this plugin loaded.
            Services::get('schema')->get(PKPSchemaService::SCHEMA_USER, true);

            Hook::add('TemplateManager::display', [$this, 'addToEditorsStep']);
            Hook::add('Template::SubmissionWizard::Section::Review', [$this, 'addTemplateToReviewStep']);
            Hook::add('Submission::validateSubmit', [$this, 'validateUserCanSubmit']);
            Event::listen(SubmissionSubmitted::class, [$this, 'clearSubmissionException']);

            Hook::add('Dispatcher::dispatch', [$this, 'setupAPIHandler']);
            Hook::add('LoadHandler', [$this, 'setupDecisionHandler']);
        }

        return $success;
    }

    public function getInstallEmailTemplatesFile()
    {
        return $this->getPluginPath() . '/emailTemplates.xml';
    }

    public function clearSubmissionException(SubmissionSubmitted $event): void
    {
        (new SubmissionLimitDAO())->clearExceptionRequestsForSubmission($event->submission->getId());
    }

    public function addUserExceptionSchema(string $hookName, array $params): bool
    {
        $schema = $params[0];
        $fields = [
            SubmissionException::REQUESTED_SUBMISSION => 'integer',
            SubmissionException::GRANTED_SUBMISSION => 'integer',
            SubmissionException::TOKEN_HASH => 'string',
            SubmissionException::TOKEN_EXPIRES_AT => 'integer',
        ];

        foreach ($fields as $name => $type) {
            $schema->properties->{$name} = (object) [
                'type' => $type,
                'validation' => ['nullable'],
                'writeDisabledInApi' => true,
                'writeOnly' => true,
                'apiSummary' => false,
            ];
        }

        return Hook::CONTINUE;
    }

    public function getDisplayName()
    {
        return __('plugins.generic.submissionsLimit.displayName');
    }

    public function getDescription()
    {
        return __('plugins.generic.submissionsLimit.description');
    }

    public function getActions($request, $actionArgs)
    {
        $actions = new Actions($this);
        return $actions->execute($request, $actionArgs, parent::getActions($request, $actionArgs));
    }

    public function manage($args, $request)
    {
        $manage = new Manage($this);
        return $manage->execute($args, $request);
    }

    public function addToEditorsStep(string $hookName, array $params): bool
    {
        $request = Application::get()->getRequest();
        $user = $request->getUser();
        $context = $request->getContext();
        $templateMgr = $params[0];

        if ($request->getRequestedPage() !== 'submission' || $request->getRequestedOp() === 'saved') {
            return Hook::CONTINUE;
        }

        $submission = $request
            ->getRouter()
            ->getHandler()
            ->getAuthorizedContextObject(Application::ASSOC_TYPE_SUBMISSION);
        $user = $user ? Repo::user()->get($user->getId()) : null;
        $limitAuthorship = $this->checkUserIsUnderLimit($user, $context);

        if (!$submission || !$submission->getData('submissionProgress') || $limitAuthorship === false) {
            return Hook::CONTINUE;
        }

        $saveFormUrl = $request->getDispatcher()->url($request, Application::ROUTE_API, $context->getPath(), "submissionsLimit/exception/" . $submission->getId());
        $exceptionSubmissionForm = new ExceptionSubmissionRequestForm(
            $saveFormUrl,
            $submission,
            $limitAuthorship,
            $user
        );

        $steps = $templateMgr->getState('steps');
        $steps = array_map(function ($step) use ($exceptionSubmissionForm) {
            if ($step['id'] === 'editors') {
                $step['sections'][] = [
                    'id' => 'submissionsLimit',
                    'name' => __('plugins.generic.submissionsLimit.stepSection.name'),
                    'description' => __('plugins.generic.submissionsLimit.stepSection.description'),
                    'type' => SubmissionHandler::SECTION_TYPE_FORM,
                    'form' => $exceptionSubmissionForm->getConfig(),
                ];
            }
            return $step;
        }, $steps);

        $templateMgr->setState(['steps' => $steps]);

        return Hook::CONTINUE;
    }

    public function addTemplateToReviewStep(string $hookName, array $params): bool
    {
        $step = $params[0]['step'];
        $templateMgr = $params[1];
        $output = &$params[2];

        if ($step === 'details') {
            $output .= $templateMgr->fetch($this->getTemplateResource('review/details.tpl'));
        }

        return Hook::CONTINUE;
    }

    public function validateUserCanSubmit(string $hookName, array $params): bool
    {
        $errors = &$params[0];
        $request = Application::get()->getRequest();
        $context = $request->getContext();
        $user = $request->getUser();
        $user = $user ? Repo::user()->get($user->getId()) : null;
        $submission = $params[1];

        if ($user && SubmissionException::isGranted($user, $submission)) {
            return Hook::CONTINUE;
        }

        $limitAuthorship = $this->checkUserIsUnderLimit($user, $context);
        if ($limitAuthorship === false) {
            return Hook::CONTINUE;
        }

        $authorshipType = $limitAuthorship->getData('type');
        $dateSubmittedFormatted = $limitAuthorship->getDateSubmittedInFormat($context);

        $limitMessage = __("plugins.generic.submissionsLimit.reviewStep.limitMessage.$authorshipType");
        $submittedMessage = __("plugins.generic.submissionsLimit.reviewStep.submittedMessage", ['dateSubmitted' => $dateSubmittedFormatted]);
        $requestMessage = __("plugins.generic.submissionsLimit.reviewStep.requestMessage");

        $errors['submissionLimit'] = [
            'limitMessage' => $limitMessage,
            'submissionTitle' => $limitAuthorship->getSubmissionTitle(),
            'submittedMessage' => $submittedMessage,
            'requestMessage' => $requestMessage
        ];

        return Hook::CONTINUE;
    }

    private function checkUserIsUnderLimit($user, $context)
    {
        $limitSingle = $this->getSetting($context->getId(), 'timeIntervalSingle');
        $limitCoauthor = $this->getSetting($context->getId(), 'timeIntervalCoauthor');

        if (!$user || !$limitSingle || !$limitCoauthor) {
            return false;
        }

        $checker = new SubmissionLimitChecker($context->getId(), $limitSingle, $limitCoauthor);
        $limitAuthorship = $checker->userIsUnderLimit($user);

        if ($limitAuthorship instanceof Authorship) {
            $timeInterval = $limitAuthorship->getData('type') === Authorship::TYPE_SINGLE
                ? $limitSingle
                : $limitCoauthor;
            $limitAuthorship->setData('timeInterval', $timeInterval);
            $limitAuthorship->setData('renewalDay', $checker->getRenewalDay($limitAuthorship, $limitSingle, $limitCoauthor));
        }

        return $limitAuthorship;
    }

    public function setupDecisionHandler(string $hookName, array $params): bool
    {
        if ($params[0] !== self::DECISION_PAGE || $params[1] !== 'decision') {
            return Hook::CONTINUE;
        }

        $params[3] = new ExceptionDecisionPageHandler($this);
        return true;
    }

    public function setupAPIHandler(string $hookname, array $params): void
    {
        $request = $params[0];
        $router = $request->getRouter();

        if (!($router instanceof \PKP\core\APIRouter)) {
            return;
        }

        if (str_contains($request->getRequestPath(), 'api/v1/submissionsLimit')) {
            $handler = new SubmissionsLimitHandler();
        }

        if (!isset($handler)) {
            return;
        }

        $router->setHandler($handler);
        $handler->getApp()->run();
        exit;
    }
}
