<?php

namespace APP\plugins\generic\submissionsLimit\classes\components\forms;

use APP\plugins\generic\submissionsLimit\classes\Authorship;
use APP\submission\Submission;
use DateTimeImmutable;
use PKP\components\forms\FieldHTML;
use PKP\components\forms\FieldOptions;
use PKP\components\forms\FieldTextarea;
use PKP\components\forms\FormComponent;

class ExceptionSubmissionRequestForm extends FormComponent
{
    public $id = 'exceptionSubmissionRequestForm';
    public $method = 'PUT';

    public function __construct(string $action, Submission $submission, Authorship $limitAuthorship)
    {
        $this->action = $action;

        $authorshipType = $limitAuthorship->getData('type');
        $limitDays = $limitAuthorship->getData('timeInterval');
        $renewalDate = (new DateTimeImmutable($limitAuthorship->getData('dateSubmitted')))
            ->modify('+' . ($limitDays + 1) . ' days')
            ->format('d/m/Y');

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
            'value' => $submission->getData('exceptionRequested') ?? '0',
        ]));

        $this->addField(new FieldTextarea('exceptionJustification', [
            'label' => __('plugins.generic.submissionsLimit.exception.justification'),
            'isRequired' => true,
            'showWhen' => ['exceptionRequested', '1'],
            'value' => $submission->getData('exceptionJustification') ?? '',
        ]));
    }
}
