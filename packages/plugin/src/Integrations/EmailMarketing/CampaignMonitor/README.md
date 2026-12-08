# Setup Guide

Connect [Campaign Monitor](https://www.campaignmonitor.com) to add or update subscribers from Freeform submissions. Each form sends subscribers to a list under the Campaign Monitor client you connect.

## Compatibility

Freeform uses an API key with Campaign Monitor’s v3.3 API. Map a subscriber’s **Name** and any custom fields on the selected list. Supported custom field types include text, number, date, single choice, and multiple choice.

## Setup Instructions

<VerticalStepWrapper>
### Find your API Key and Client ID

In Campaign Monitor, open **Account settings → API keys**. Copy the **API Key** and the **Client ID** for the client whose lists you want to use. [Campaign Monitor’s credential guide](https://help.campaignmonitor.com/s/article/api-keys)

</StepMarkdown>
### Connect Campaign Monitor in Freeform

Enter your Campaign Monitor **API Key** and **Client ID** in this integration, then click **Save**.

</StepMarkdown>
### Verify credentials

Click **Verify credentials**. The **Authorized** status confirms the API key can reach the account. If the expected lists are missing in the form builder, check that the **Client ID** belongs to the client that owns those lists.

</StepMarkdown>
### Configure the Form

Open the form in the builder and enable the Campaign Monitor connection in **Integrations**.

1. Choose the **Target Email Field** and the destination **Mailing List**.
2. Select a consent checkbox as the **Opt-in Field** if only opted-in submissions should be sent. Freeform skips submissions where the selected field is unchecked.
3. Under **Custom Fields**, map the subscriber’s **Name** and any list fields you want to populate, then save the form.

</StepMarkdown>
<span class="note warning"><b>Check consent and resubscription.</b> Freeform requests resubscription and restarts subscription-based autoresponders for returning subscribers. It also sends **Yes** for email tracking and SMS consent. Campaign Monitor records SMS consent only when a mobile number is supplied, and Freeform’s built-in mapping sends no mobile number. Configure your form to collect the applicable consent before sending submissions. <a href="https://www.campaignmonitor.com/api/v3-3/subscribers/">Campaign Monitor subscriber API</a></span>

## Test the Connection

Send a submission to a designated test list and verify list membership, the mapped values, and any confirmation email configured for the list. Submit again with the same test email and a changed mapped value to confirm Campaign Monitor updates the subscriber. If you configured an **Opt-in Field**, check that a submission with the box unchecked leaves the test subscriber’s data untouched.

---

<small>Do you need more from this integration? Is the integration you're looking for not here? Solspace offers [custom software development services](https://docs.solspace.com/support/custom-development/) to build any feature or change you need.</small>
