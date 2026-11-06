<script>
    $(function() {ldelim}
        let form = $('#submissionsLimitSettingsForm');
        let summary = form.find('#submissionsLimitSummary');
        let summaryTemplate = summary.attr('data-template');

        form.pkpHandler('$.pkp.controllers.form.AjaxFormHandler');

        function updateSummary() {ldelim}
            let numberOfSubmissions = form.find('input[id^="numberOfSubmissions-"]').val().trim();
            let timeInterval = form.find('input[id^="timeInterval-"]').val().trim();

            if (!/^[1-9][0-9]*$/.test(numberOfSubmissions) || !/^[1-9][0-9]*$/.test(timeInterval)) {ldelim}
                summary.hide().empty();
                return;
            {rdelim}

            summary.show();
            summary.text(summaryTemplate
                .split('__NUMBER_OF_SUBMISSIONS__').join(numberOfSubmissions)
                .split('__TIME_INTERVAL__').join(timeInterval));
        {rdelim}

        form.on('input change', 'input[id^="numberOfSubmissions-"], input[id^="timeInterval-"]', updateSummary);
        updateSummary();
    {rdelim});
</script>

<form class="pkp_form" id="submissionsLimitSettingsForm" method="post" action="{url router=$smarty.const.ROUTE_COMPONENT op="manage" category="generic" plugin=$pluginName verb="settings" save=true}">
    <div id="submissionsLimitSettings">
        {csrf}
        {include file="controllers/notification/inPlaceNotification.tpl" notificationId="submissionsLimitSettingsFormNotification"}
        {fbvFormArea}
            {fbvFormSection label="plugins.generic.submissionsLimit.settings.numberOfSubmissions" required=true}
                {fbvElement type="text" id="numberOfSubmissions" label="plugins.generic.submissionsLimit.settings.numberOfSubmissions.description" value=$numberOfSubmissions|escape size=$fbvStyles.size.MEDIUM}
            {/fbvFormSection}
            {fbvFormSection label="plugins.generic.submissionsLimit.settings.timeInterval" required=true}
                {fbvElement type="text" id="timeInterval" label="plugins.generic.submissionsLimit.settings.timeInterval.description" value=$timeInterval|escape size=$fbvStyles.size.MEDIUM}
            {/fbvFormSection}
            {capture assign="summaryTemplate"}{translate key="plugins.generic.submissionsLimit.settings.summary" numberOfSubmissions="__NUMBER_OF_SUBMISSIONS__" timeInterval="__TIME_INTERVAL__"}{/capture}
            <span id="submissionsLimitSummary" data-template="{$summaryTemplate|escape}" aria-live="polite"></span>
        {/fbvFormArea}
        {fbvFormButtons}
    </div>
</form>
