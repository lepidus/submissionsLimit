<div v-if="errors.submissionLimit" class="submissionWizard__reviewPanel">
    <div class="submissionWizard__reviewPanel__header">
        <h3 id="review-plugin-submissions-limit">
            {translate key="plugins.generic.submissionsLimit.displayName"}
        </h3>
    </div>
    <div class="submissionWizard__reviewPanel__body">
        <div class="submissionWizard__reviewPanel__item">
            <notification type="warning">
                <icon icon="exclamation-triangle" :inline="true"></icon>
                {{ errors.submissionLimit.limitMessage }}
            </notification>
            <h4 class="submissionWizard__reviewPanel__item__header" style="text-align: justify;">
                {{ errors.submissionLimit.submissionTitle }}
            </h4>    
            <div class="submissionWizard__reviewPanel__item__value">
                {{ errors.submissionLimit.submittedMessage }}<br><br>
                {{ errors.submissionLimit.requestMessage }}
            </div>
        </div>
    </div>
</div>