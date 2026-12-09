# Setup Guide

Send Freeform submissions to leads, deals, contacts, and accounts through the Zoho CRM REST API v2.

## Setup Instructions

### 1. Copy Freeform’s return URI

Copy the **OAuth 2.0 Return URI** from the environment you want to authorize.

### 2. Register a server-based application

In the [Zoho API Console](https://api-console.zoho.com/), sign in with your Zoho account and create a **Server-based Applications** client. Enter a client name and your site’s **Homepage URL**. Paste the exact URI from Freeform into **Authorized Redirect URIs**, create the client, and copy its **Client ID** and **Client Secret**. [Zoho’s application registration guide](https://www.zoho.com/developer/oauth/register-app.html)

### 3. Save and authorize the connection

Enter the **Client ID** and **Client Secret** in Freeform, save, and click **Authorize**. Sign in to the Zoho CRM organization you want to connect and grant access using a user who can read module and field settings and create or update records in the modules you plan to use.

For a Zoho sandbox or developer organization, use the corresponding mode under **Advanced settings** and authorize against that organization. When moving from staging to production, add the production return URI to the Zoho client and authorize from the production control panel.

### 4. Map and test the form

In the form builder’s **Integrations** tab, enable Zoho. Turn on **Map Leads**, **Map Deals**, **Map Account**, or **Map Contact** for the modules you want to send to. Map the required fields for your Zoho layouts, including any required custom fields. Save the form and send a test submission. Confirm that the expected records, values, and links appear in Zoho.

## How records are matched

- **Leads and deals:** Freeform sends a create request for each mapped record. For deals, set **Deal Stage** to a stage in your Zoho pipeline. When the setting is unset, Freeform uses `Qualification`.
- **Accounts and contacts:** Zoho creates or updates accounts by **Account Name** and contacts by **Email**. Test again with the same name or email and a changed value to confirm the intended record is updated.
- **Related records:** When the same submission maps an account, contact, and deal, Freeform uses the returned record IDs to link them. If the form maps both a contact and a deal, set **Default Contact Role ID** to the Zoho role you want on the deal.

## Troubleshooting

- **Authorization fails:** Compare the exact Freeform return URI with the one saved in Zoho. If you use a different Zoho data center, check the client’s regional settings. [Zoho’s data center guide](https://www.zoho.com/crm/developer/docs/api/v8/multi-dc.html)
- **A lead or contact is missing:** Check the Freeform integration log for Zoho’s response. Check the required name field in the destination layout. Zoho’s announced API changes allow layouts to require **First Name** or **Last Name**. [Zoho’s mandatory field update](https://help.zoho.com/portal/en/community/topic/crm-developer-update-mandatory-field-behavior-changes-in-zoho-crm-apis)
- **Requests fail with a TLS error:** Zoho is ending support for older cipher suites across all data centers by **December 31, 2026**. Test from the Craft server so the check uses the same runtime as Freeform. [Zoho’s TLS update and test](https://help.zoho.com/portal/en/community/topic/crm-security-update-deprecation-of-weak-tls-cipher-suites-action-required)

---

<small>Do you need more from this integration? Is the integration you're looking for not here? Solspace offers [custom software development services](https://docs.solspace.com/support/custom-development/) to build any feature or change you need.</small>
