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
use APP\plugins\generic\submissionsLimit\classes\Authorship;
use PKP\plugins\Hook;
use APP\plugins\generic\submissionsLimit\classes\settings\Actions;
use APP\plugins\generic\submissionsLimit\classes\settings\Manage;
use APP\plugins\generic\submissionsLimit\classes\SubmissionLimitChecker;

class SubmissionsLimitPlugin extends GenericPlugin
{
    public function register($category, $path, $mainContextId = null)
    {
        $success = parent::register($category, $path, $mainContextId);

        if (Application::isUnderMaintenance()) {
            return true;
        }

        if ($success && $this->getEnabled($mainContextId)) {
            Hook::add('Template::SubmissionWizard::Section::Review', [$this, 'addTemplateToReviewStep']);
            Hook::add('Submission::validateSubmit', [$this, 'validateUserCanSubmit']);
        }

        return $success;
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

        $limitSingle = $this->getSetting($context->getId(), 'timeIntervalSingle');
        $limitCoauthor = $this->getSetting($context->getId(), 'timeIntervalCoauthor');

        if (!$user || !$limitSingle || !$limitCoauthor) {
            return Hook::CONTINUE;
        }

        $checker = new SubmissionLimitChecker($limitSingle, $limitCoauthor);
        $limitAuthorship = $checker->userIsUnderLimit($user);

        if ($limitAuthorship !== false) {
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
        }

        return Hook::CONTINUE;
    }
}
