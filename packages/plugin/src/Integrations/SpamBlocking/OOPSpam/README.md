# OOPSpam

OOPSpam scores final form submissions for spam. Freeform marks submissions at or above the **Spam Score Threshold** as spam.

## Set up the integration

1. Copy your API key from the [OOPSpam dashboard](https://app.oopspam.com/).
2. Enter it in **API Key** and choose a **Spam Score Threshold**. Start with the default of **3**.
3. Choose whether the integration should be **Enabled by default**, then click **Save**.
4. Open your form in the builder and select **Integrations → Spam Blocking → OOPSpam**. Enable the integration, review the threshold, and save the form.
5. Submit a test entry with representative form values.

## Setup help and settings

<details>
<summary>Find and store the API key</summary>

Use the key shown in **Your API key** on the OOPSpam dashboard. Keep it on the server. You can reference it with an environment variable such as `$OOPSPAM_API_KEY`.

</details>

<details>
<summary>Choose a spam score threshold</summary>

OOPSpam returns scores from 0 to 6. A lower threshold flags more submissions. You can override the default threshold for an individual form in its integration settings.

Freeform applies your site’s spam handling settings when the threshold is met. If OOPSpam returns no verdict, Freeform logs the issue and continues processing.

</details>

<details>
<summary>What OOPSpam checks</summary>

Freeform sends Text and Textarea field values, the first valid Email field value, and the visitor’s public IP address when available. Encrypted fields are skipped.

</details>
