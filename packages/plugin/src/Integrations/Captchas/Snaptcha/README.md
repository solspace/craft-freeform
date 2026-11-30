# Snaptcha

Freeform uses the Snaptcha Craft plugin to generate and verify an invisible token on the final page of server-rendered forms.

## Set up the integration

1. Install and enable the [Snaptcha plugin](https://plugins.craftcms.com/snaptcha) in Craft.
2. Open Freeform’s **Integrations → CAPTCHAs → Snaptcha**. Choose whether it should be **Enabled by default**, then click **Save**.
3. Open your form in the builder and select **Integrations → CAPTCHAs → Snaptcha**. Enable the integration, review its settings, and save the form.
4. Open the form on your website. Wait at least the configured minimum submit time, then submit a test entry.

## Setup help and settings

<details>
<summary>Configure validation in Craft</summary>

Freeform generates the hidden input and validates it for each form that enables the integration. Leave Snaptcha’s site-wide **Validation Enabled** setting off when Freeform is the only integration using it.

If you use Snaptcha’s site-wide validation for other forms, add the controller action `freeform/submit/index` to Snaptcha’s **Exclude Controller Actions** setting so Freeform can validate its forms at the appropriate step.

The [Snaptcha documentation](https://putyourlightson.com/plugins/snaptcha) explains token expiration, minimum submit time, and one-time keys. Keep forms that use Snaptcha outside shared page caches so each visitor gets a current token.

</details>

<details>
<summary>Choose failure settings</summary>

- **Display Error Message** lets the visitor try again. Enter a custom message in **Error Message**.
- **Send to Spam Folder** marks the submission as spam when Snaptcha rejects a token.

</details>
