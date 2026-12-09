# HubSpot Setup

Add **HubSpot** in Freeform’s CRM integrations. This option uses HubSpot’s `2026-09` APIs for properties, CRM records, and associations. Existing service-key connections keep their credentials and mappings.

## Create and authorize a connection

1. In HubSpot, go to **Development → Keys → Service keys** and choose **Create service key**. A Super Admin or a user with Developer tools access can create a key. [HubSpot Service Key guide](https://developers.hubspot.com/docs/apps/developer-platform/build-apps/authentication/account-service-keys)
2. Grant read and write access for each object you plan to map. Freeform always needs `crm.objects.contacts.read` to authorize the connection. A Contacts-only setup needs just the Contacts row. [HubSpot properties API scopes](https://developers.hubspot.com/docs/api-reference/latest/crm/properties/get-properties)

   | Object | Read | Write |
   | --- | --- | --- |
   | Contacts | `crm.objects.contacts.read` | `crm.objects.contacts.write` |
   | Companies | `crm.objects.companies.read` | `crm.objects.companies.write` |
   | Deals | `crm.objects.deals.read` | `crm.objects.deals.write` |

3. Open the key in HubSpot and choose **Show**, then **Copy**.
4. In Craft, go to **Freeform → Integrations → CRM** and add **HubSpot**. Enter the key or a Craft environment variable such as `$HUBSPOT_SERVICE_KEY` in **Service Key**. Freeform adds the Bearer prefix.
5. Save and click **Verify credentials**. This checks Contact read access. Field discovery and a test submission verify the permissions for each mapped object.

## Replacing an existing HubSpot connection

If you use the legacy OAuth integration, switch to a service-key connection in Freeform 5 before upgrading to Freeform 6. Set up the new connection alongside the existing one. Recreate and test each form’s mappings on a QA copy with only the new connection enabled. After the test passes, enable the new connection on the live form and disable the old connection for that form in the same save. Keep the old connection available until every form that uses it has been switched.

## Map and test a form

In the form builder, open **Integrations**, enable the new connection, and turn on mapping for the objects you want to send. Map writable standard and custom HubSpot properties. Properties that require sensitive or highly sensitive access are outside the field discovery for this option.

- **Contacts** use the mapped email address to find and update existing contacts. If there is no match, Freeform creates a contact. The Service Key option uses the submitted email for lookup and does not look up contacts by the `hubspotutk` tracking cookie. [HubSpot Contacts API](https://developers.hubspot.com/docs/api-reference/latest/crm/objects/contacts/guide)
- **Companies** use the mapped company domain to find an existing company. Map the domain itself, such as `example.com`. Freeform creates a company if there is no match and reports an error if the domain matches multiple companies. [HubSpot Companies API](https://developers.hubspot.com/docs/api-reference/latest/crm/objects/companies/guide)
- **Deals** create a new record per submission by default. To update the same existing deal on each submission, set **Existing Deal Record ID** in the form’s integration settings. For new deals, map **Deal Name** and **Deal Stage**. If you use multiple pipelines, also map **Pipeline**. Use HubSpot’s internal pipeline and stage IDs. [HubSpot Deals API](https://developers.hubspot.com/docs/api-reference/latest/crm/objects/deals/guide)

Save the form and send a test submission. In HubSpot, verify each mapped record and its associations. Freeform creates default associations between each pair of records it creates or updates for that submission. [HubSpot default associations API](https://developers.hubspot.com/docs/api-reference/latest/crm/associations/associate-records/update-association)

<span class="note warning">Avoid using HubSpot’s <a href="https://knowledge.hubspot.com/forms/use-non-hubspot-forms">Collected Forms</a> feature alongside this integration. HubSpot’s tracking code can capture the same form separately, including incomplete submit attempts.</span>
