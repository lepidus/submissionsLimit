<!doctype html>
<html lang="{$decisionLocale|escape:'html':'UTF-8'}">
    <head>
        <meta charset="utf-8">
        <title>{"plugins.generic.submissionsLimit.displayName"|translate|escape:'html':'UTF-8'}</title>
    </head>
    <body>
        <main>
            <p{if $decisionConfirmation} id="decision-question"{/if}>{$decisionMessage|escape:'html':'UTF-8'}</p>
            {if $decisionConfirmation}
                <form id="decision-form" method="post" action="{$decisionConfirmation.action|escape:'html':'UTF-8'}"
                      data-csrf-token="{$decisionConfirmation.csrfToken|escape:'html':'UTF-8'}"
                      data-error="{"plugins.generic.submissionsLimit.exception.decisionFailed"|translate|escape:'html':'UTF-8'}">
                    <input type="hidden" name="decision" value="{$decisionConfirmation.decision|escape:'html':'UTF-8'}">
                    <input type="hidden" name="userId" value="{$decisionConfirmation.userId|escape:'html':'UTF-8'}">
                    <input type="hidden" name="token" value="{$decisionConfirmation.token|escape:'html':'UTF-8'}">
                    <button type="submit" aria-describedby="decision-question" disabled>{"common.confirm"|translate|escape:'html':'UTF-8'}</button>
                </form>
                <p id="decision-status" role="status"></p>
                <script nonce="{$decisionConfirmation.nonce|escape:'html':'UTF-8'}">
                    {literal}
                    const form = document.getElementById('decision-form');
                    const status = document.getElementById('decision-status');
                    const button = form.querySelector('button');
                    form.addEventListener('submit', async (event) => {
                        event.preventDefault();
                        button.disabled = true;
                        status.textContent = '';
                        try {
                            const response = await fetch(form.action, {
                                method: 'POST',
                                credentials: 'same-origin',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-Token': form.dataset.csrfToken,
                                },
                                body: JSON.stringify(Object.fromEntries(new FormData(form))),
                            });
                            const data = await response.json();
                            if (response.ok && data.message) {
                                form.remove();
                                status.textContent = data.message;
                                return;
                            }
                            status.textContent = data.errorMessage || form.dataset.error;
                        } catch {
                            status.textContent = form.dataset.error;
                        }
                        button.disabled = false;
                    });
                    button.disabled = false;
                    {/literal}
                </script>
            {/if}
        </main>
    </body>
</html>
