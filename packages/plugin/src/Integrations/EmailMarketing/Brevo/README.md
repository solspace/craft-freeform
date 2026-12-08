# Setup Guide

Connect [Brevo](https://www.brevo.com), formerly **Sendinblue**, to add or update contacts from Freeform submissions and add them to a list. Freeform connects to Brevo’s v3 API with a standard API key.

## Setup Instructions

<VerticalStepWrapper>
### Create a Brevo API key

In Brevo, go to **Settings → SMTP & API → API Keys & MCP** and select **Generate API key**. Name the key, choose an expiry, and copy the key when Brevo displays it. Leave **Create MCP server API key** off.

If you restrict the key’s permissions, allow **Account → Read** for credential verification and **Contacts → All** for reading lists and contact attributes and creating or updating contacts.

- [Create and manage API keys](https://help.brevo.com/hc/en-us/articles/209467485-Create-and-manage-your-API-keys)
- [About API key permissions](https://help.brevo.com/hc/en-us/articles/40158285046930-About-API-key-permissions)

</StepMarkdown>
### Save and verify the connection

Enter the **API Key** in this integration, click **Save**, then click **Verify credentials**. An **Authorized** status confirms Freeform can reach your Brevo account.

If verification fails, check that the key is active and that Brevo allows API requests from your Craft server’s outbound IP address. If verification passes but lists or attributes are missing, check the key’s **Contacts** permissions. [Brevo’s IP authorization guide](https://help.brevo.com/hc/en-us/articles/5740111683858-Authorize-and-block-IP-addresses-for-API-security)

</StepMarkdown>
### Configure the form

Enable the Brevo connection in the form builder’s **Integrations** tab. Choose the **Target Email Field** and destination **Mailing List**. If you only want opted-in submissions sent to Brevo, select an **Opt-in Field**. Freeform skips the integration when that field is unchecked.

Under **Contact Attributes**, map the fields you want to send to Brevo, then save the form. The opt-in field controls whether Freeform sends the submission. The built-in connection sends contacts directly to Brevo’s Contacts API and does not initiate Brevo’s double opt-in confirmation flow.

</StepMarkdown>
### Test the connection

Submit to a test list and verify the contact’s list membership and mapped attributes. Submit again with the same email and a changed attribute to confirm the existing contact is updated. If you configured an **Opt-in Field**, also test an unchecked submission.

</StepMarkdown>
<span class="note warning"><b>Matching contacts.</b> Freeform asks Brevo to update existing contacts and merge identifier conflicts. If a mapped identifier such as an SMS or WhatsApp number belongs to a different contact, Brevo can merge the records. Map those identifiers only when they belong to the person submitting the form. <a href="https://developers.brevo.com/reference/create-contact">Brevo’s contact API</a></span>

---

<small>Do you need more from this integration? Is the integration you're looking for not here? Solspace offers [custom software development services](https://docs.solspace.com/support/custom-development/) to build any feature or change you need.</small>
