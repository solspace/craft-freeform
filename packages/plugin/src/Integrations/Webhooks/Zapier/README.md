# Setup Guide

Send Freeform submissions to Zapier with **Webhooks by Zapier**. This feature requires a paid Zapier plan after any trial. [Zapier’s webhook trigger guide](https://help.zapier.com/hc/en-us/articles/8496288690317-Trigger-Classic-Zaps-from-webhooks)

## Setup Instructions

### 1. Create a Catch Hook trigger

Create a Classic Zap. For the trigger, select **Webhooks by Zapier → Catch Hook**. Leave **Pick Off A Child Key** blank to use the whole submission, then copy the webhook URL from the **Test** tab. Treat this URL like a password.

### 2. Connect Freeform and enable the form

Enter the URL in **Webhook URL**, or reference a Craft environment variable such as `$FREEFORM_ZAPIER_WEBHOOK_URL`. Save the connection.

In the form builder’s **Integrations** tab, enable the connection and save the form. To send only matching submissions, add an integration rule.

### 3. Capture a sample and map your action

Submit the form with sample values in every field you plan to use in Zapier, including optional fields. In the Zap editor, return to the trigger’s **Test** tab and click **Test trigger**. Select the sample, then use its fields to configure and test your Zap action.

### 4. Publish and verify the Zap

Publish the Zap and confirm it’s on. Send a fresh submission, then check **Zap History** and the destination app to verify the action and its values. If Zapier shows no run, check the webhook URL, the form’s integration rules, and Freeform’s integration log. If the Zap changes owners, copy its current webhook URL into Freeform. [Zapier webhook troubleshooting](https://help.zapier.com/hc/en-us/articles/8496291737485-Troubleshoot-webhooks-in-Zapier)

## Example Output

Freeform sends the same JSON as [Generic Webhooks](https://docs.solspace.com/craft/freeform/v5/integrations/generic-webhooks/#example-output). Form details are nested under `form`. Submission metadata and field handles are top-level keys. The **Catch Hook** trigger parses the JSON and exposes its fields for mapping.

```json
{
  "form": {
    "id": 7,
    "name": "Contact Us",
    "handle": "contactUs",
    "color": "#807447",
    "description": "",
    "returnUrl": ""
  },
  "id": 618,
  "dateCreated": {
    "date": "2026-12-08 09:30:00.000000",
    "timezone_type": 3,
    "timezone": "America/Winnipeg"
  },
  "uid": "1880fb76-d616-4c37-ac02-fc0c1765f349",
  "token": "example-submission-token",
  "name": "Sam Rivera",
  "email": "sam@example.com"
}
```

---

<small>Do you need more from this integration? Is the integration you're looking for not here? Solspace offers [custom software development services](https://docs.solspace.com/support/custom-development/) to build any feature or change you need.</small>
