<script>
    $(function() {ldelim}
        let form = $('#submissionsLimitSettingsForm');
        form.pkpHandler('$.pkp.controllers.form.AjaxFormHandler');
    {rdelim});
</script>

<form class="pkp_form" id="submissionsLimitSettingsForm" method="post" action="{url router=$smarty.const.ROUTE_COMPONENT op="manage" category="generic" plugin=$pluginName verb="settings" save=true}">
    <div id="submissionsLimitSettings">
        {csrf}
        {include file="controllers/notification/inPlaceNotification.tpl" notificationId="submissionsLimitSettingsFormNotification"}
        <p style="text-align: justify; margin-bottom: 1rem">{translate key="plugins.generic.submissionsLimit.settings.description"}</p>
        {fbvFormArea}
            {fbvFormSection label="plugins.generic.submissionsLimit.settings.timeIntervalSingle" required=true}
                {fbvElement type="text" id="timeIntervalSingle" label="plugins.generic.submissionsLimit.settings.timeIntervalSingle.description" value=$timeIntervalSingle|escape size=$fbvStyles.size.MEDIUM}
            {/fbvFormSection}
            {fbvFormSection label="plugins.generic.submissionsLimit.settings.timeIntervalCoauthor" required=true}
                {fbvElement type="text" id="timeIntervalCoauthor" label="plugins.generic.submissionsLimit.settings.timeIntervalCoauthor.description" value=$timeIntervalCoauthor|escape size=$fbvStyles.size.MEDIUM}
            {/fbvFormSection}
        {/fbvFormArea}
        {fbvFormButtons}
    </div>
</form>
