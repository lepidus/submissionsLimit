<?php

namespace APP\plugins\generic\submissionsLimit\classes\components\forms;

use APP\core\Application;
use APP\plugins\generic\submissionsLimit\classes\Authorship;
use APP\plugins\generic\submissionsLimit\classes\SubmissionException;
use APP\submission\Submission;
use PKP\components\forms\FieldHTML;
use PKP\components\forms\FieldOptions;
use PKP\components\forms\FieldTextarea;
use PKP\components\forms\FormComponent;
use PKP\user\User;

class ExceptionSubmissionRequestForm extends FormComponent
{
    public $id = 'exceptionSubmissionRequestForm';
    public $method = 'PUT';

    public function __construct(string $action, Submission $submission, Authorship $limitAuthorship, ?User $user = null)
    {
        $this->action = $action;

        $activeSubmission = $user ? SubmissionException::getActiveSubmission($user) : null;
        if ($activeSubmission) {
            $messageKey = (int) $activeSubmission->getId() !== (int) $submission->getId()
                ? 'activeRequest'
                : (SubmissionException::isGranted($user, $submission) ? 'granted' : 'pending');
            $this->addField(new FieldHTML('exceptionStatus', [
                'description' => __('plugins.generic.submissionsLimit.exception.' . $messageKey),
            ]));
            return;
        }

        $authorshipType = $limitAuthorship->getData('type');
        $limitDays = $limitAuthorship->getData('timeInterval');
        $context = Application::get()->getRequest()->getContext();
        $renewalDate = $limitAuthorship->getRenewalDayInFormat($context);

        $this->addField(new FieldHTML('submissionLimitNotice', [
            'description' => __('plugins.generic.submissionsLimit.exception.notice.' . $authorshipType, [
                'submissionTitle' => htmlspecialchars($limitAuthorship->getSubmissionTitle(), ENT_QUOTES, 'UTF-8'),
                'limitDays' => $limitDays,
                'renewalDate' => $renewalDate,
            ]),
        ]));

        $this->addField(new FieldOptions('exceptionRequested', [
            'label' => __('plugins.generic.submissionsLimit.exception.request'),
            'type' => 'radio',
            'isRequired' => true,
            'options' => [
                ['value' => '1', 'label' => __('common.yes')],
                ['value' => '0', 'label' => __('common.no')],
            ],
            'value' => '0',
        ]));

        $this->addField(new FieldTextarea('exceptionJustification', [
            'label' => __('plugins.generic.submissionsLimit.exception.justification'),
            'isRequired' => true,
            'showWhen' => ['exceptionRequested', '1'],
            'value' => '',
        ]));
    }
}
