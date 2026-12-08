# Setup Guide

Connect the [Campaign plugin by PutYourLightsOn](https://putyourlightson.com/plugins/campaign) to add Freeform submissions to a mailing list in the same Craft install. This integration works with Campaign 3.x on Craft 5.

## Setup Instructions

<VerticalStepWrapper>
### Add the Campaign integration

Install and enable Campaign in Craft and create at least one mailing list. Click **Save** on this Campaign integration. Freeform detects the installed plugin. The connection uses Craft directly and does not require an API key. If Freeform shows **Verify credentials**, use it to confirm that Campaign is installed.

</StepMarkdown>
### Configure the form

Enable the Campaign connection in the form builder’s **Integrations** tab. Choose the **Target Email Field** and a **Mailing List**. On a multi-site install, Freeform includes lists from all sites and shows the site beside each list name.

If you only want opted-in submissions sent to Campaign, select an **Opt-in Field**. Freeform skips the integration when the selected field is unchecked. Under **Custom Fields**, map fields from Campaign’s contact field layout, such as plain text, numbers, or checkboxes. Save the form.

</StepMarkdown>
### Test the subscription

Send a submission with a test address. In Campaign, open the selected mailing list and check the contact and mapped fields. Campaign uses the mailing list type’s subscription verification setting. If verification is required, open the confirmation email and confirm the test subscription before checking that it is active.

</StepMarkdown>
</VerticalStepWrapper>

---

<small>Do you need more from this integration? Is the integration you're looking for not here? Solspace offers [custom software development services](https://docs.solspace.com/support/custom-development/) to build any feature or change you need.</small>
