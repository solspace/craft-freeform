# HubSpot Setup Guide

<span class="note warning"><b>HubSpot API support.</b> HubSpot ends support for the CRM v4 associations API in March 2027. For new connections, choose <b>HubSpot (Service Key)</b> to use the date-based <code>2026-09</code> API. Existing connections keep their credentials and mappings. To switch, set up and test a separate connection before disabling the old one. <a href="https://developers.hubspot.com/changelog/deprecating-support-for-hubspot-v4-apis">HubSpot’s v4 support announcement</a></span>

<h2 id="switch-existing-connection">Switch an existing connection to HubSpot (Service Key)</h2>

1. Open **HubSpot (Service Key)** from the warning. Create a separate connection and follow **Show Instructions** there to create the key, save the connection, and authorize it. Keep the old HubSpot connection enabled while you prepare the new one.
2. For each form using the old connection, note its enabled CRM objects and field mappings. Recreate those mappings on the new connection in a QA copy of the form. Enable only the new connection on the QA copy so one test submission does not send data twice.
3. Send a test submission and verify the mapped records and associations in HubSpot. If you rely on identifying contacts, map an email address. The Service Key connection uses email for contact lookup.
4. Once the test passes, open the live form’s **Integrations** settings. Enable and map the new connection, disable the old connection for that form, and save both changes together. Keep the old connection available until you have switched every form that uses it.

## 1. Connect and authorize

1. Open **Freeform → Integrations → CRM → HubSpot** in Craft.
2. Enter your existing Private App token or a Service Key in **Access Token**. Paste the credential by itself. Freeform adds the `Bearer` prefix. Both credential types use the same API versions in this integration.
3. Click **Save**, then **Authorize**. The **Authorized** status confirms Freeform can read contacts.

A working Private App token can stay in use. If you need a new credential for this connection, a HubSpot super admin or a user with Developer tools access can create a Service Key under **Development → Keys → Service keys**. [HubSpot’s Service Key guide](https://developers.hubspot.com/docs/apps/developer-platform/build-apps/authentication/account-service-keys)

Grant read and write scopes for each object you plan to map. Always include `crm.objects.contacts.read` for authorization.

| CRM object | Read scope | Write scope |
| --- | --- | --- |
| Contacts | `crm.objects.contacts.read` | `crm.objects.contacts.write` |
| Companies | `crm.objects.companies.read` | `crm.objects.companies.write` |
| Deals | `crm.objects.deals.read` | `crm.objects.deals.write` |

## 2. Map a form

Open the form builder, go to **Integrations → HubSpot**, and enable the connection for that form. Turn on mapping for each CRM object you want to send, then map Freeform fields to the available standard or custom HubSpot properties.

- **Contacts** are matched by email. If there’s no email match and the HubSpot tracking cookie is available, Freeform tries to find the contact by that cookie. Freeform updates a matching contact or creates a new one. [HubSpot tracking code](https://knowledge.hubspot.com/reports/install-the-hubspot-tracking-code)
- **Companies** are matched by domain. Freeform uses the mapped company domain, then tries the mapped website or contact email domain. Freeform updates a matching company or creates a new one.
- **Deals** are created for each submission with mapped deal values. Freeform links the contact, company, and deal whenever the corresponding records are available.

### Optional settings

- **IP Address Field** sends the submitter’s IP address to the custom HubSpot contact property whose handle you enter.
- **Append checkbox group field values** merges submitted selections with existing checkbox selections on contact or company updates. Each object has its own setting.

## 3. Send a test submission

Save the form and send a test submission. Check that the mapped records and associations appear in HubSpot.

<span class="note warning">Turn off HubSpot’s <a href="https://knowledge.hubspot.com/forms/use-non-hubspot-forms">Collected Forms</a> feature for forms handled by this integration to avoid unintended submissions.</span>

---

<small>Need a feature this integration doesn’t cover? Solspace offers [custom software development](https://docs.solspace.com/support/custom-development/).</small>
