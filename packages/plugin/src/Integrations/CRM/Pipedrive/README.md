# Pipedrive v2 setup

Send Freeform submissions to Pipedrive to create **People**, **Organizations**, **Deals**, and **Leads**. Freeform uses API v2 for people, organizations, deals, their field definitions, and duplicate searches. Lead creation, lead field definitions, notes, and the connection check use API v1.

## Connect your account

1. In Craft, open **Freeform → Integrations → CRM → Pipedrive v2** and copy the **OAuth 2.0 Return URI**.
2. Set up a private app in Pipedrive with that exact callback URL. See **Set up a private OAuth app** below.
3. Enter the app’s **Client ID** and **Client Secret** in Freeform. Optionally set **User ID** to assign ownership of new records or enable **Detect Duplicates** to look for existing people and organizations.
4. Click **Save**, then **Authorize**. Select the intended Pipedrive company and click **Allow and Install**. The connection shows **Authorized** when you return to Freeform.

<details>
<summary>Set up a private OAuth app</summary>

For testing, request a free [Pipedrive developer sandbox](https://developers.pipedrive.com/) and sign in to it. Open **Developer Hub** from the Pipedrive account menu.

1. Choose **Create an app → Create private app**. Enter an app name and paste Freeform’s **OAuth 2.0 Return URI** into **Callback URL**.
2. In **OAuth & access scopes**, choose **Full access** for **Deals**, **Contacts**, and **Leads**. Enable **Search for all data** if you use **Detect Duplicates**.
3. Leave **Installation URL** blank and save. Copy **Client ID** and **Client Secret** from the same tab into Freeform.

A draft private app works for users in its sandbox. For production, create a private app with the production Craft return URI, select **Change to live**, and authorize with the production Pipedrive account. Create a separate app for each environment with a different callback URL. [Pipedrive’s private app guide](https://pipedrive.readme.io/docs/marketplace-registering-a-private-app)

</details>

## Map your form

1. Open the form builder, select **Integrations**, and enable your **Pipedrive v2** connection. Select the record types you want to create.
2. Map the relevant Freeform fields to the standard or custom Pipedrive fields. For example, map a person’s name and email, the organization name, and the deal title.
3. Set **Stage ID** to send deals to a specific stage. Map **Note** to attach a note to a deal or lead.
4. Save the form and submit a test entry. In Pipedrive, check the mapped email, other mapped values, and the links between the deal, person, and organization if those mappings are enabled. If you mapped a lead or note, verify it as well.

<details>
<summary>Duplicate detection and record links</summary>

**Detect Duplicates** updates a person whose email matches and reuses an organization whose name matches exactly. Each submission can still create a deal or lead. Freeform links mapped records when the corresponding person and organization are available.

</details>

<details>
<summary>Required fields on your Pipedrive plan</summary>

On plans where Pipedrive disables required-field metadata, Freeform can still load the available mapping fields. Check Pipedrive for the fields required by your account and verify that your test record has those values.

</details>

## Switch an existing connection from Pipedrive v1

Switch in Freeform 5 before upgrading to Freeform 6.

1. Authorize a separate **Pipedrive v2** connection. Review the v1 **User ID** and **Detect Duplicates** settings.
2. On a QA copy of the form, enable only v2. Recreate the record mappings from v2’s field list. Review custom fields and options, **Stage ID**, and any integration rules. Compare the test records in Pipedrive with the intended mappings.
3. Apply the verified v2 mapping to the live form, disable v1 on that form, and save both changes together. Repeat for each form using the v1 connection.

---

<small>Need help with a custom integration? Solspace offers [custom software development](https://docs.solspace.com/support/custom-development/).</small>
