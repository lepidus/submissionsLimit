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
                {{ errors.submissionLimit.message }}
            </notification>
            {{ errors.submissionLimit.submissionTitle }}
        </div>
    </div>
</div>