<?php

namespace APP\plugins\generic\submissionsLimit\classes\components\forms;

use PKP\components\forms\FormComponent;
use APP\submission\Submission;

class ExceptionSubmissionRequestForm extends FormComponent
{
    public $id = 'exceptionSubmissionRequestForm';
    public $method = 'PUT';

    public function __construct(string $action, Submission $submission)
    {
        $this->action = $action;
    }
}
