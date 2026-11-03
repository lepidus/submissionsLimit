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
}
