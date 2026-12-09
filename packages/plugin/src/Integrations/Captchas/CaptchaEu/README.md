# Captcha.eu

Freeform loads Captcha.eu on the final page of a form and checks the visitor’s solution on your server before accepting the submission.

## Set up the integration

1. Add the domain that serves your form in the [Captcha.eu dashboard](https://www.captcha.eu/login).
2. Enter that domain’s **Public Key** and **REST Key** in Freeform.
3. Keep the default **Endpoint** unless Captcha.eu supplies a custom HTTPS endpoint.
4. Choose whether the integration should be **Enabled by default**, then click **Save**.
5. Open your form in the builder and select **Integrations → CAPTCHAs → Captcha.eu**. Enable the integration, review its settings, and save the form.
6. Submit a test entry from the configured domain.

## Setup help and settings

<details>
<summary>Find and store your keys</summary>

Open **Domains** in the Captcha.eu dashboard and select the domain that serves your form. Copy its public key into **Public Key** and its REST key into **REST Key**.

The public key is used in the browser. Keep the REST key on the server. You can reference it with an environment variable such as `$CAPTCHA_EU_REST_KEY`.

</details>

<details>
<summary>Choose failure settings</summary>

- **Display Error Message** lets the visitor retry. Enter a custom message in **Error Message**.
- **Send to Spam Folder** marks the submission as spam when Captcha.eu rejects a solution.

Missing solutions and unavailable verification show an error so visitors can retry.

</details>

<details>
<summary>Use a custom headless frontend</summary>

Load the [Captcha.eu SDK](https://docs.captcha.eu/install) with the public key and endpoint from the form’s CAPTCHA metadata. Serialize the solution as JSON and submit it using the CAPTCHA name from that metadata.

</details>
