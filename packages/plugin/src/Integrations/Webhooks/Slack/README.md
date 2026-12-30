# Setup Guide

Post a message to Slack when someone submits a Freeform form. Each incoming webhook posts to the destination you choose in Slack.

## Setup Instructions

### 1. Create a Slack incoming webhook

Open [Slack’s app settings](https://api.slack.com/apps) and choose an existing app or create one for your workspace. Open **Incoming Webhooks**, turn on **Activate Incoming Webhooks**, and select **Add New Webhook to Workspace**. Choose the destination and authorize the app. To choose a private channel, join it first.

Copy the generated URL from **Webhook URLs for Your Workspace**. Treat it like a password. [Slack’s incoming webhook setup guide](https://docs.slack.dev/messaging/sending-messages-using-incoming-webhooks/)

### 2. Save the connection in Freeform

Paste the URL into **Webhook URL**, or reference a Craft environment variable such as `$FREEFORM_SLACK_WEBHOOK_URL`. Enter a default **Message** and save. The message supports standard Freeform Twig variables and Slack’s text formatting. An admin can turn on **Allow advanced Craft Twig** for integrations that need Craft functions or queries. Existing Slack integrations keep their Twig behavior on upgrade.

### 3. Enable Slack on the form

In the form builder’s **Integrations** tab, enable the Slack connection you saved. Use the default message or customize it for that form. To post only for matching submissions, add an integration rule. Save the form.

### 4. Verify the webhook

Submit a test entry and check that the message appears in the expected Slack destination. If it’s missing, check the form’s integration rules, the webhook URL, and the Freeform integration log.

## Example Slack Message

This example shares the form name and the submission ID when one is available. Add individual field values only when the channel should receive them. [Slack’s message formatting guide](https://docs.slack.dev/messaging/formatting-message-text/)

```twig
New submission for *{{ form.name }}*
{% if submission and submission.id %}
Submission ID: {{ submission.id }}
{% endif %}
```

---

<small>Do you need more from this integration? Is the integration you're looking for not here? Solspace offers [custom software development services](https://docs.solspace.com/support/custom-development/) to build any feature or change you need.</small>
