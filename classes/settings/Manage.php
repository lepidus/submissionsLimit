<?php

namespace APP\plugins\generic\submissionsLimit\classes\settings;

use APP\template\TemplateManager;
use PKP\core\JSONMessage;
use APP\notification\NotificationManager;
use APP\plugins\generic\submissionsLimit\classes\settings\SettingsForm;

class Manage
{
    private $plugin;

    public function __construct(&$plugin)
    {
        $this->plugin = &$plugin;
    }

    public function execute($args, $request)
    {
        $context = $request->getContext();
        $contextId = ($context == null) ? 0 : $context->getId();

        switch ($request->getUserVar('verb')) {
            case 'settings':
                $form = new SettingsForm($this->plugin, $contextId);

                if ($request->getUserVar('save')) {
                    $form->readInputData();
                    if ($form->validate()) {
                        $form->execute();
                        $notificationManager = new NotificationManager();
                        $notificationManager->createTrivialNotification($request->getUser()->getId());
                        return new JSONMessage(true);
                    }
                } else {
                    $form->initData();
                }

                return new JSONMessage(true, $form->fetch($request));
        }

        return new JSONMessage(false);
    }
}
