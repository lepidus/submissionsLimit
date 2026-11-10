<?php

namespace APP\plugins\generic\submissionsLimit\classes\settings;

use PKP\form\Form;
use APP\template\TemplateManager;
use APP\core\Application;
use PKP\form\validation\FormValidatorCustom;
use PKP\form\validation\FormValidatorCSRF;
use PKP\form\validation\FormValidatorPost;

class SettingsForm extends Form
{
    public const CONFIG_VARS = [
        'timeIntervalSingle' => 'int',
        'timeIntervalCoauthor' => 'int',
    ];

    public $contextId;
    public $plugin;

    public function __construct($plugin, $contextId)
    {
        $this->contextId = $contextId;
        $this->plugin = $plugin;
        parent::__construct($plugin->getTemplateResource('settingsForm.tpl'));

        $this->addCheck(new FormValidatorPost($this));
        $this->addCheck(new FormValidatorCSRF($this));

        foreach (self::CONFIG_VARS as $configName => $configType) {
            $this->addCheck(new FormValidatorCustom(
                $this,
                $configName,
                "required",
                "plugins.generic.submissionsLimit.settings.invalidValue.timeInterval",
                function ($value) {
                    return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false;
                }
            ));
        }
    }

    public function initData()
    {
        $contextId = $this->contextId;
        $plugin = &$this->plugin;

        foreach (self::CONFIG_VARS as $configVar => $type) {
            $this->setData($configVar, $plugin->getSetting($contextId, $configVar));
        }
    }

    public function readInputData()
    {
        $this->readUserVars(array_keys(self::CONFIG_VARS));
    }

    public function fetch($request, $template = null, $display = false)
    {
        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign('pluginName', $this->plugin->getName());
        $templateMgr->assign('applicationName', Application::get()->getName());
        return parent::fetch($request, $template, $display);
    }

    public function execute(...$functionArgs)
    {
        $plugin = &$this->plugin;
        $contextId = $this->contextId;

        foreach (self::CONFIG_VARS as $configVar => $type) {
            $plugin->updateSetting($contextId, $configVar, $this->getData($configVar), $type);
        }
    }
}
