# Setup Guide

Freeform sends a server-side `POST` with a JSON body containing form details and submission values. It skips spam submissions and follows any rules you set for the integration.

## Setup Instructions

### 1. Add the webhook URL

Enter the receiving endpoint in **Webhook URL** and save. The endpoint should accept `POST` requests with `Content-Type: application/json`. You can also reference a Craft environment variable such as `$FREEFORM_WEBHOOK_URL`.

### 2. Enable the webhook on the form

Open the form builder’s **Integrations** tab, select the webhook you saved, and enable it. To send only matching submissions, add a rule for the integration. Save the form.

### 3. Verify the webhook

Submit the form with test data. Check that the endpoint received the payload and returned a successful HTTP status, then verify any downstream action. If the request is missing or failed, check the integration rules, Freeform’s logs, and the receiving service’s logs.

## Example Output

Freeform puts form details under `form` and uses field handles as top-level keys. For a saved submission, the payload also includes the submission metadata shown below. File Upload fields send asset metadata.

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

If your endpoint requires custom headers or a different payload, see [Custom Webhook Types](https://docs.solspace.com/craft/freeform/v5/developer/webhooks/).

---

<small>Do you need more from this integration? Is the integration you're looking for not here? Solspace offers [custom software development services](https://docs.solspace.com/support/custom-development/) to build any feature or change you need.</small>
