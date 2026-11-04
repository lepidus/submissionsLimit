<script>
    $(function() {ldelim}
        $('#submissionsLimitSettingsForm').pkpHandler('$.pkp.controllers.form.AjaxFormHandler');
    {rdelim});
</script>

<form class="pkp_form" id="submissionsLimitSettingsForm" method="post" action="{url router=$smarty.const.ROUTE_COMPONENT op="manage" category="generic" plugin=$pluginName verb="settings" save=true}">
    <div id="submissionsLimitSettings">
        {csrf}
        {include file="controllers/notification/inPlaceNotification.tpl" notificationId="submissionsLimitSettingsFormNotification"}
    </div>
</form>