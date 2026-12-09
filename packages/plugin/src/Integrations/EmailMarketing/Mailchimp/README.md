# Setup Guide

Connect [Mailchimp](https://mailchimp.com) to add or update audience contacts from Freeform submissions. Map contact fields, tags, groups, and marketing permissions on each form.

## Compatibility

Freeform connects with OAuth 2.0 and uses the Mailchimp Marketing API v3.

### Fields

Freeform can map Mailchimp audience fields for text, website or URL, dropdown, radio, number, phone, date, birthday, and ZIP code. It also supports [contact tags](#contact-tags), [contact groups](#contact-groups), and [marketing permissions](#marketing-permissions).

## Duplicate Check & Update

Freeform matches contacts by email address in the selected audience. A repeat submission updates the mapped details on that contact.

## Setup Instructions

<VerticalStepWrapper>
### Copy the Freeform callback URL

Copy the **OAuth 2.0 Return URI** shown in this integration. Use the URL from the Craft environment you want to connect.

</StepMarkdown>
### Register an OAuth app in Mailchimp

In Mailchimp, open **Account & Billing → Extras → Registered Apps** and select **Register an App**. Paste Freeform’s callback URL into **Redirect URI** exactly as it appears in Craft. Save the app and copy its **Client ID** and **Client Secret**. [Mailchimp’s OAuth setup guide](https://mailchimp.com/developer/marketing/build/start-developing/set-up-an-oauth-app)

</StepMarkdown>
### Save the connection

Enter the Mailchimp **Client ID** and **Client Secret** in Freeform, then click **Save**.

</StepMarkdown>
### Authorize the connection

Click **Authorize**, sign in to the Mailchimp account that owns your audience, and select **Allow**. Freeform shows **Authorized** when the connection is ready.

</StepMarkdown>
### Configure the Form

Open the form in the builder and enable your Mailchimp connection in the **Integrations** tab.

1. Choose the **Target Email Field** and the **Mailing List** that corresponds to your Mailchimp audience.
2. If only opted-in submissions should be sent, select an **Opt-in Field**. Freeform skips submissions where that field is unchecked.
3. Turn on **Use Double Opt-in** if contacts should confirm by email. Freeform sends the contact as pending so Mailchimp can send the confirmation.
4. Map **Contact Fields** and any tags, groups, or marketing permissions you need, then save the form.

</StepMarkdown>
<span class="note warning"><b>Moving to production.</b> Register the exact callback URL from your production Freeform connection in Mailchimp and authorize from production.</span>

## Additional Features

### Contact Tags

Map a field that contains tag names. Use a comma-separated list when a single field value contains multiple tags.

By default, Freeform removes existing tags that aren’t included in the submission. An empty tag selection can clear the contact’s tags. Turn on **Append Tags on Update Instead of Overwriting** on the form to keep existing tags and add new ones.

### Contact Groups

Map a field that contains the group option name exactly as it appears in Mailchimp, including capitalization. For multiple group options in a single text value, separate the names with commas.

### Marketing Permissions

Map each Mailchimp permission to its own Freeform field, such as a checkbox. A nonempty consent value enables the permission. An empty value for a mapped permission disables it.

## Test the Connection

Use a test audience or a designated test contact. Submit the same email twice and verify the contact is updated in the selected audience. If you enable double opt-in, check for the confirmation email and verify the contact’s status after confirming. If you map tags or marketing permissions, test both selected and empty values.

---

<small>Do you need more from this integration? Is the integration you're looking for not here? Solspace offers [custom software development services](https://docs.solspace.com/support/custom-development/) to build any feature or change you need.</small>
