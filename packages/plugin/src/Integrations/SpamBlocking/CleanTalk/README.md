# CleanTalk

CleanTalk checks the visitor’s details and submitted text for spam when a form reaches its final submission.

## Set up the integration

1. Add your site in the [CleanTalk Anti-Spam dashboard](https://cleantalk.org/my/) and copy its **Access Key**.
2. Enter the access key in Freeform’s **API Key** field. Choose whether the integration should be **Enabled by default**, then click **Save**.
3. Open your form in the builder and select **Integrations → Spam Blocking → CleanTalk**. Enable the integration and save the form.
4. Submit a test entry with representative form values.

## Setup help and settings

<details>
<summary>Find and store the access key</summary>

Open the site’s entry in the Anti-Spam dashboard and use its key icon. Keep the access key on the server. You can reference it in Freeform with an environment variable such as `$CLEANTALK_API_KEY`.

See [CleanTalk’s website setup guide](https://cleantalk.org/help/add-website) for help finding the key.

</details>

<details>
<summary>What CleanTalk checks</summary>

Freeform sends Text and Textarea field values, the first valid Email field value, and request details such as IP address, user agent, and referrer. Encrypted fields are skipped. For submissions without text, Freeform uses CleanTalk’s check for forms such as sign-ups.

When CleanTalk flags a submission, Freeform marks it as spam and applies your site’s spam handling settings. If CleanTalk returns no verdict, Freeform logs the issue and continues processing.

</details>
