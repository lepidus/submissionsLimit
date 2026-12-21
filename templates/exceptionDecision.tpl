{capture assign="pageTitle"}
    {translate key="plugins.generic.submissionsLimit.displayName"}
{/capture}

{include file="frontend/components/header.tpl" pageTitleTranslated=$pageTitle}

<div class="page">
    <h1>{$pageTitle|escape}</h1>

    <p{if $decisionConfirmation} id="decision-question"{/if}>{$decisionMessage|escape:'html':'UTF-8'}</p>
    {if $decisionConfirmation}
        <form class="cmp_form" method="post" action="{$decisionConfirmation.action|escape:'html':'UTF-8'}">
            {csrf}
            <input type="hidden" name="decision" value="{$decisionConfirmation.decision|escape:'html':'UTF-8'}">
            <input type="hidden" name="userId" value="{$decisionConfirmation.userId|escape:'html':'UTF-8'}">
            <input type="hidden" name="token" value="{$decisionConfirmation.token|escape:'html':'UTF-8'}">
            {if $decisionConfirmation.decision === 'reject'}
                <p>
                    <label class="label" for="rejectionJustification">
                        {"plugins.generic.submissionsLimit.exception.rejectionJustification"|translate|escape:'html':'UTF-8'}
                    </label>
                    <textarea id="rejectionJustification" name="rejectionJustification" rows="4" required{if $decisionConfirmation.invalidRejectionJustification} aria-invalid="true" aria-describedby="rejection-justification-error"{/if}></textarea>
                </p>
                {if $decisionConfirmation.invalidRejectionJustification}
                    <p class="pkp_form_error" id="rejection-justification-error">
                        {"plugins.generic.submissionsLimit.exception.rejectionJustificationRequired"|translate|escape:'html':'UTF-8'}
                    </p>
                {/if}
            {/if}
            <button class="cmp_button" type="submit" aria-describedby="decision-question">{"common.confirm"|translate|escape:'html':'UTF-8'}</button>
        </form>
    {/if}
</div>

{include file="frontend/components/footer.tpl"}
