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
use PKP\plugins\Hook;
use APP\plugins\generic\submissionsLimit\classes\settings\Actions;
use APP\plugins\generic\submissionsLimit\classes\settings\Manage;

class SubmissionsLimitPlugin extends GenericPlugin
{
    public function register($category, $path, $mainContextId = null)
    {
        $success = parent::register($category, $path, $mainContextId);

        if (Application::isUnderMaintenance()) {
            return true;
        }

        // if ($success && $this->getEnabled($mainContextId)) {
        // }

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
}
