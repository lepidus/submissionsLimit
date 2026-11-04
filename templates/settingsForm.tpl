<script>
    $(function() {ldelim}
        $('#submissionsLimitSettingsForm').pkpHandler('$.pkp.controllers.form.AjaxFormHandler');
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
        {/fbvFormArea}
        {fbvFormButtons}
    </div>
</form>