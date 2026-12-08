# Setup Guide

Connect Freeform to [Insightly CRM](https://www.insightly.com/) to create leads using REST API v3.1. The integration supports standard lead fields and supported editable custom fields.

## Connect your account

1. Open **User Settings** from the Insightly CRM profile menu. Copy the key and account URL from the **API** section. [Insightly’s API key and URL guide](https://support.insight.ly/en-us/Knowledge/article/9549/Find_your_API_key_and_url/)
2. Enter the key in Freeform’s **API Token** field or reference a Craft environment variable.
3. In **API URL**, enter your account’s API host, such as `https://api.na1.insightly.com`. Freeform adds the `/v3.1` path.
4. Save and click **Verify credentials**. Look for an **Authorized** status.

## Map and test the form

1. In the form builder, open **Integrations → Insightly**, enable the integration, and turn on **Map to Leads**.
2. Map **Last Name** and any other lead fields you need. **Lead Source** and **Lead Status** expect numeric Insightly IDs.
3. Save and submit a test entry. Confirm that the new lead and its mapped values appear in Insightly.

---

<small>Do you need more from this integration? Solspace offers [custom software development services](https://docs.solspace.com/support/custom-development/).</small>
