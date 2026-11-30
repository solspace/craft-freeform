# Akismet

Akismet checks submitted content for spam when a visitor submits the final page of a form. The check runs on your server.

## Set up the integration

1. Copy the API key from your [Akismet account](https://akismet.com/account/).
2. Enter it in **API Key**, choose whether the integration should be **Enabled by default**, and click **Save**.
3. Open your form in the builder and select **Integrations → Spam Blocking → Akismet**. Enable the integration and save the form.
4. Submit a test entry with representative form values.

## Setup help and settings

<details>
<summary>Store the API key</summary>

Keep the API key on the server. Enter it directly or reference an environment variable such as `$AKISMET_API_KEY`.

</details>

<details>
<summary>What Akismet checks</summary>

Freeform sends the site URL, Text and Textarea field values, the first valid Email field value, and request details such as IP address, user agent, and referrer. Encrypted fields are skipped.

When Akismet flags a submission, Freeform marks it as spam and applies your site’s spam handling settings. If Akismet returns no verdict, Freeform logs the issue and continues processing.

</details>
