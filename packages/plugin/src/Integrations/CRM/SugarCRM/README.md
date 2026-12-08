# Setup Guide

Connect SugarAI, formerly SugarCRM, to create leads, contacts, accounts, and opportunities through the Sugar REST API v11.

## Setup Instructions

### 1. Allow Freeform in Sugar

In your Sugar instance, go to **Admin → Configure API Platforms**. Add `freeform` and save. Use a Sugar account that can sign in with a username and password, read Leads for the connection check, and create records in the modules you plan to map. [Sugar’s API platform settings](https://support.sugarai.com/documentation/sugar_versions/26.2/serve/administration_guide/developer_tools/)

### 2. Save and authorize the connection

In **Domain Name**, enter your Sugar instance’s URL, for example `https://your-company.sugarcrm.eu`. Enter the Sugar **Username** and **Password**, save, and click **Authorize**.

If authorization fails, check the URL, the credentials, and the `freeform` API platform entry. If your organization uses SSO, confirm with your Sugar administrator that the account can authenticate through Sugar’s password-based API login. [Sugar REST API authentication](https://support.sugarai.com/documentation/sugar_developer/sugar_developer_guide_26.1/integration/web_services/rest_api/)

### 3. Configure the form

In the form builder’s **Integrations** tab, enable **SugarAI**. Turn on **Map to Leads**, **Map to Contacts**, **Map to Accounts**, or **Map to Opportunities** for each record type you want to create. Map the Sugar fields your instance requires and save the form. Freeform loads supported standard and custom fields from each module.

### 4. Verify a test submission

Submit a test entry and check that the expected records and mapped values appear in Sugar. Freeform sends a create request for each enabled, mapped record type. If a record is missing, check the account’s module permissions, required fields, and Freeform’s logs.

---

<small>Do you need more from this integration? Is the integration you're looking for not here? Solspace offers [custom software development services](https://docs.solspace.com/support/custom-development/) to build any feature or change you need.</small>
