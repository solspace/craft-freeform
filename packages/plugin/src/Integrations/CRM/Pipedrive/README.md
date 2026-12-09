# Pipedrive v1 setup

<span class="note warning"><b>Pipedrive API v1 support.</b> Pipedrive has ended support for the v1 endpoints this connection uses to save deals, people, and organizations and to search for duplicates. Use <b>Pipedrive v2</b> for new connections. Set up and test a separate v2 connection before switching your live forms. <a href="https://developers.pipedrive.com/changelog/post/deprecated-apiv1-endpoints-become-out-of-support">Pipedrive’s API v1 support notice</a></span>

<h2 id="switch-existing-connection">Switch an existing connection to Pipedrive v2</h2>

1. Open **Pipedrive v2** from the warning, or find it under **Freeform → Integrations → CRM**. Use **Show Instructions** there to set up and authorize a separate connection. Review the v1 connection’s **User ID** and **Detect Duplicates** settings as you configure v2.
2. For each affected form, note the enabled record types, mappings, stage, and integration rules. Recreate them on a QA copy with only v2 enabled. Select the destinations from v2’s field list and check email, phone, and custom option mappings.
3. Submit test data and check the records, mapped values, deal stage, and record links in Pipedrive. If you use **Detect Duplicates**, submit again with the same email and organization name to verify that v2 updates the matching person and reuses the organization.
4. On the live form, apply the verified v2 configuration, disable v1 for that form, and save both changes together. Repeat for every affected form. Keep the v1 connection available for reference until you have verified v2 delivery on all of them.

## Review an existing v1 connection

In **Freeform → Integrations → CRM**, open the existing Pipedrive v1 connection to review its OAuth settings. Open each form’s **Integrations** tab to check its mappings. **Authorized** confirms Freeform can authenticate with Pipedrive. Verify delivery separately in Pipedrive because the authentication check uses a different API endpoint.

<details>
<summary>Reauthorize an existing connection</summary>

If you need to reauthorize while preparing the migration, check that the existing private app’s **Callback URL** exactly matches the **OAuth 2.0 Return URI** in Freeform. Use the app’s **Client ID** and **Client Secret**, then click **Save → Authorize** and select the intended Pipedrive company.

The connection uses full access to **Deals**, **Contacts**, and **Leads** for mapped records. **Detect Duplicates** uses **Search for all data**. Follow [Pipedrive’s private app guide](https://pipedrive.readme.io/docs/marketplace-registering-a-private-app) to review the app’s OAuth settings.

</details>

---

<small>Need help with a custom integration? Solspace offers [custom software development](https://docs.solspace.com/support/custom-development/).</small>
