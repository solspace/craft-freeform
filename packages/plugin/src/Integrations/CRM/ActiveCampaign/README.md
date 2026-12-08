# ActiveCampaign CRM setup

Use **ActiveCampaign under CRM** to sync contacts and accounts and create deals. This connection uses the ActiveCampaign v3 API.

## Connect ActiveCampaign

In ActiveCampaign, go to **Settings → Developer** and copy the **API URL** and **API Key**. In Freeform, paste the key into **API Token** and copy the API URL as shown in ActiveCampaign. Save the connection and click **Verify credentials**. [Find your API credentials in ActiveCampaign](https://help.activecampaign.com/hc/en-us/articles/207317590-Getting-started-with-the-API).

### Configure the form

1. If the form creates deals, set the connection’s **Pipeline** and **Stage** by name or ID. Set **Owner** by username or ID unless the ActiveCampaign pipeline assigns owners automatically.
2. In the form builder’s **Integrations** tab, enable the CRM connection. Turn on the record types you need: **Map to Contact**, **Map to Deal**, or **Map to Account**. Map the applicable standard and custom fields.
3. For contacts, map **Email**. For accounts, map **Name**. For deals, map **Title**, **Value**, and **Currency**. Provide the pipeline, stage, and owner through the connection settings or the deal mappings. Enable contact mapping so the deal can be linked to its primary contact.

Freeform matches contacts by email and reuses matching accounts by name. Each qualifying submission can create a new deal. If a contact is already linked to a different account, Freeform leaves that association in place.

### Subscribe from the CRM connection

To subscribe a CRM contact without adding a separate Email Marketing connection, map the contact’s **List** field to a numeric ActiveCampaign list ID. Use a field populated only when the submitter has opted in. The CRM connection does not use the Email Marketing **Opt-in Field** setting.

### Test the connection

Submit test data and verify the expected contact, account, or deal in ActiveCampaign. For a deal, check the primary contact, pipeline, stage, owner, and value. ActiveCampaign requires custom fields without defaults to be present when a deal is created. Freeform sends its mapped deal custom fields after creation, so set defaults in ActiveCampaign for required custom fields and test before going live. [ActiveCampaign’s deal requirements](https://developers.activecampaign.com/reference/create-a-deal-new)

---

<small>Do you need more from this integration? Is the integration you're looking for not here? Solspace offers [custom software development services](https://docs.solspace.com/support/custom-development/) to build any feature or change you need.</small>
