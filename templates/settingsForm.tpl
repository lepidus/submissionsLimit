<script>
    $(function() {ldelim}
        var $form = $('#submissionsLimitSettingsForm');
        var $summary = $form.find('#submissionsLimitSummary');
        var summaryTemplate = $summary.attr('data-template');

        $form.pkpHandler('$.pkp.controllers.form.AjaxFormHandler');

        function updateSummary() {ldelim}
            var numberOfSubmissions = $form.find('#numberOfSubmissions').val().trim();
            var timeInterval = $form.find('#timeInterval').val().trim();

            $summary.toggle(numberOfSubmissions !== '' && timeInterval !== '');
            $summary.text(summaryTemplate
                .split('__NUMBER_OF_SUBMISSIONS__').join(numberOfSubmissions)
                .split('__TIME_INTERVAL__').join(timeInterval));
        {rdelim}

        $form.on('input change', '#numberOfSubmissions, #timeInterval', updateSummary);
        updateSummary();
    {rdelim});
</script>

<form class="pkp_form" id="submissionsLimitSettingsForm" method="post" action="{url router=$smarty.const.ROUTE_COMPONENT op="manage" category="generic" plugin=$pluginName verb="settings" save=true}">
    <div id="submissionsLimitSettings">
        {csrf}
        {include file="controllers/notification/inPlaceNotification.tpl" notificationId="submissionsLimitSettingsFormNotification"}
        {fbvFormArea}
            {fbvFormSection label="plugins.generic.submissionsLimit.settings.numberOfSubmissions" required=true}
                {fbvElement type="text" id="numberOfSubmissions" label="plugins.generic.submissionsLimit.settings.numberOfSubmissions.description" value=$numberOfSubmissions|escape size=$fbvStyles.size.SMALL}
            {/fbvFormSection}
            {fbvFormSection label="plugins.generic.submissionsLimit.settings.timeInterval" required=true}
                {fbvElement type="text" id="timeInterval" label="plugins.generic.submissionsLimit.settings.timeInterval.description" value=$timeInterval|escape size=$fbvStyles.size.SMALL}
            {/fbvFormSection}
            {capture assign="summaryTemplate"}{translate key="plugins.generic.submissionsLimit.settings.summary" numberOfSubmissions="__NUMBER_OF_SUBMISSIONS__" timeInterval="__TIME_INTERVAL__"}{/capture}
            <span id="submissionsLimitSummary" data-template="{$summaryTemplate|escape}" aria-live="polite"></span>
        {/fbvFormArea}
        {fbvFormButtons}
    </div>
</form>
