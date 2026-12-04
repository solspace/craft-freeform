# Microsoft Dynamics 365

Create Leads, Accounts, and Contacts from Freeform submissions using the Microsoft Dataverse Web API. Link a new Contact to a company using its Account in Dynamics. This integration requires Freeform Pro and a Dynamics 365 commercial cloud environment with the applicable tables installed.

## Set up Microsoft Entra and Dataverse

**Microsoft Entra ID** handles work-account sign-in and gives Freeform its own app identity. **Microsoft Dataverse** stores the Leads, Accounts, and Contacts you work with in Dynamics 365 Sales. If your organization already uses Dynamics 365 Sales, you typically already have both. Ask your Microsoft or Dynamics administrator to use your existing Entra tenant and Sales environment for the steps below.

### Register the app in Microsoft Entra

1. In the [Microsoft Entra admin center](https://entra.microsoft.com/), go to **Entra ID → App registrations → New registration**. Name the app and choose **Single tenant only** (sometimes shown as **Accounts in this organizational directory only**). Leave **Redirect URI** blank and select **Register**.
2. On the app's **Overview** page, copy the **Application (client) ID** and **Directory (tenant) ID**.
3. Go to **Certificates & secrets → Client secrets → New client secret**. Choose an expiration date and select **Add**. Copy the secret from the **Value** column immediately. Freeform uses this value to authenticate. Record the expiration date so you can replace the secret before it expires.

Freeform uses OAuth client credentials for server-to-server authentication. No interactive Microsoft sign-in, delegated `user_impersonation` permission, or refresh token is required.

### Create the Dataverse security role and application user

In the [Power Platform admin center](https://admin.powerplatform.microsoft.com/), go to **Manage → Environments**, open the Dynamics environment, and go to **Settings → Users + permissions → Security roles**. Create a dedicated role in the business unit the application user will use. In the role editor, choose **Show all tables** if you only see already assigned tables. Assign the following privileges and save the role.

| Table | Privileges | Access level |
| --- | --- | --- |
| **Lead**, if mapping Leads | **Create**, **Read** | **User** |
| **Account**, if mapping Accounts | **Create**, **Read** | **User** |
| **Contact**, if mapping Contacts | **Create**, **Read** | **User** |
| **Entity**, **Attribute**, and **Relationship Entity** | **Read** | **Organization** |

Some Dynamics interfaces call **Attribute** the **Field** table and **Relationship Entity** the **Relationship** table. The three Organization-level privileges allow Freeform to discover the schema in this environment. Secured fields and custom server-side logic may require additional permissions.

To link a new Contact to an Account, also grant **Append** on **Contact** and **Read** and **Append To** on the **Account** being linked. **User** access is enough for records owned by the application user. For an existing Account owned by someone else, give the application user access to that record at the narrowest scope that works.

Return to **Settings → Users + permissions → Application users**. Select **New app user → Add an app**, find the Entra registration by name or client ID, and select it. Choose the business unit, assign the dedicated role, confirm the role selection, and select **Create**. Verify that the application user appears as **Active** before connecting Freeform.

For details, see Microsoft's [server-to-server setup guide](https://learn.microsoft.com/en-us/power-apps/developer/data-platform/use-single-tenant-server-server-authentication) and [application user guide](https://learn.microsoft.com/en-us/power-platform/admin/manage-application-users).

## Connect Freeform

1. In **Freeform → Integrations → CRM**, select **MS Dynamics 365**.
2. Enter the Dynamics environment URL, such as `https://yourorg.crm.dynamics.com`, along with the tenant ID, client ID, and client secret value. Copy the URL from the environment details in Power Platform. Regional hosts such as `https://yourorg.crm4.dynamics.com` and the corresponding `.api.crm4.dynamics.com` host are supported. Enter the URL without `/api/data/v9.2` or another path.
3. Select **Save**, then **Authorize**. When Freeform shows **Authorized**, test field discovery and record creation using the form steps below.

All four connection settings support environment variables. A client secret entered directly is encrypted by Freeform. Authorization verifies the application identity. Field discovery and record creation also depend on the application's Dataverse role.

## Map a form

1. Open the form's Integrations tab and enable the Dynamics integration.
2. Enable **Map to Leads**, **Map to Accounts**, and **Map to Contacts** as needed.
3. Map the appropriate fields. Supported writable standard and custom fields are loaded automatically from the selected environment. Use **Refresh** after changing Dynamics fields or choices.
4. Include all fields required by the customer's setup. Map **Account Name** (`name`) when creating Accounts. For Leads and Contacts, typical mappings include `firstname`, `lastname`, `emailaddress1`, and the Lead topic (`subject`). Freeform displays the required status reported by Dynamics. Custom business logic may impose additional requirements.
5. Configure Freeform's integration rules if records should only be sent for certain submissions, such as when an opt-in checkbox is selected.
6. Save and submit sample data through the published form or a test page that renders it. Verify the expected records in Dynamics. The builder's Preview disables submissions and external requests.

The integration creates a new record for each enabled category with a nonempty mapping. A category with no mapped values is skipped. Leads remain independent of Contacts and Accounts.

### Link a Contact to a company

Under **Contacts → Contact Company**, choose one of these options.

| Option | Behavior |
| --- | --- |
| **No Account** | Creates a standalone Contact. |
| **Existing Account** | Links the Contact to the Account whose GUID you enter in **Existing Account ID**. Use the ID of an Account in the connected Dynamics environment. |
| **Account Created by This Submission** | Uses the ID of the Account created through **Map to Accounts**. Map **Account Name** so the submission produces an Account. |

Verify the link in the Contact's **Company** field in Dynamics. Account mapping creates a new Account on each eligible submission. For repeated submissions that should go to a single company, use an existing Account ID.

## Field values

| Dynamics field | Supported value |
| --- | --- |
| Text, email, phone, URL, multiline text | Text. Multiple Freeform values are joined with commas. |
| Whole number | An integer, including zero or negative values. |
| Decimal or floating point | A number with a dot as its decimal separator, without currency symbols or thousands separators. |
| Yes/No | A checkbox or `true`/`false`, `1`/`0`, `yes`/`no`, `on`/`off`. An empty value is false. |
| Choice | The underlying numeric option value, not the display label. Options are fetched from Dynamics. |
| Multiple choices | An array of numeric option values, or comma-separated numeric values. |
| Date Only behavior | A Freeform Date & Time field or a `YYYY-MM-DD` value. The calendar date is preserved. |
| User Local date/time behavior | A Freeform Date & Time field or an ISO 8601 timestamp with an offset, such as `2026-09-16T14:30:00-05:00`. |

Use Dynamics option values as the values of corresponding Freeform options. For example, a choice labeled **Website** may have an underlying value of `100000002`; map that number. Blank values are omitted, except Yes/No fields, which send false. Zero and negative numbers are preserved. Dynamics validates field lengths, numeric ranges, permissions, and its own business logic.

Field mapping excludes read-only and calculated fields, general lookup fields, owners, state/status, currency, large integers, files/images, and Time Zone Independent dates. Use **Contact Company** for the Contact-to-Account relationship. Custom tables, Opportunities, updates to existing records, on-premises Dynamics, Business Central, Finance and Operations, and sovereign clouds are outside the supported scope.

## Duplicates and errors

The integration asks Dynamics to apply its configured duplicate-detection rules. If Dynamics reports a duplicate, the integration reports an error; it does not update, merge or silently skip the existing record. Duplicate detection must be enabled with applicable published rules in the customer's environment. Without those rules, repeated submissions can create additional records.

API failures use Freeform's normal integration error handling and logs. A missing field, insufficient permission, invalid choice, expired secret, or custom validation rule can prevent creation. Refresh field mappings after changing the Dynamics schema. Authentication errors include Microsoft's numeric AADSTS code when available. Dataverse HTTP errors report the status without retaining request or response contents.

Freeform sends the mapped Lead first, then the Account, then the Contact. The requests are separate operations. If a write fails, earlier successful records remain and Freeform stops before sending any remaining records. If Dynamics confirms Account creation without returning its ID, Freeform stops before sending a Contact that needs that Account. A timeout or server error can occur after Dynamics has created a record.

### Recover a failed delivery

1. Find the affected submission and integration error in Freeform. To capture record-level details for future submissions, use **Freeform → Settings → Logging → Classic Logging** at **Info** level. In the Integrations Log, each attempted record write reports its type and outcome, the Freeform submission ID when available, and the created Dynamics record ID when Dataverse supplies it.
2. Check Dynamics for each mapped record type. Use the logged record ID where available. When creation could not be confirmed, have your Dynamics administrator search for the record using the submission details and timestamp before attempting recovery.
3. After correcting the original error, create only the missing record in Dynamics using the original submission. Resending the entire Freeform submission can create duplicates. Freeform does not automatically retry Dynamics writes.

---

<small>Do you need more from this integration? Is the integration you're looking for not here? Solspace offers [custom software development services](https://docs.solspace.com/support/custom-development/) to build any feature or change you need.</small>
