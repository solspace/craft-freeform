# Dotdigital v3 Setup Guide

Choose Dotdigital v3 for new connections. Freeform uses Dotdigital’s v3 Contacts API to create or update a contact by email and add them to the selected list. It uses Dotdigital’s v2 endpoints for account information, lists, and contact field discovery. [Dotdigital’s API version guide](https://marketing.developer.dotdigital.com/docs/getting-started-with-the-api)

## 1. Connect and authorize

1. In Dotdigital Marketing, go to **Settings → Access → API users** and select **New user**. Set a password, enable the API user, and save. Copy the generated email address. [Dotdigital’s API user setup](https://marketing.help.dotdigital.com/en/articles/8199489-create-an-api-user)
2. In Craft, open **Freeform → Integrations → Email Marketing → Dotdigital v3**. Enter the generated **API User Email** and the **API User Password**.
3. Optionally select an **Email Opt In Type** and **Email Type**. Freeform sends only the selections you make. Forms can override those settings.
4. Click **Save**, then **Verify credentials**. **Authorized** confirms that Freeform can connect to the Dotdigital account.

## Replacing an existing Dotdigital v2 connection

Create the v3 connection alongside v2. Recreate each form’s mappings on a QA copy with only v3 enabled, then check list membership, mapped data, confirmation, and resubscription. When the tests pass, enable and map v3 on the live form and disable v2 for that form in the same save.

## 2. Map a form

1. In the form builder, open **Integrations** and enable your Dotdigital v3 connection.
2. Select the **Target Email Field** and destination **Mailing List**.
3. If the form should only send contacts who opt in, select an **Opt-in Field**. Freeform skips submissions where the selected field is unchecked or empty.
4. Under **Contact Data**, map the standard or custom Dotdigital fields you want to populate. Freeform sends nonempty values and leaves existing contact data intact when a mapped field is blank. [Dotdigital contact import](https://marketing.developer.dotdigital.com/reference/importcontact)

## 3. Test subscription behavior

<span class="note warning">Freeform v3 requests resubscription without a confirmation challenge unless you select <b>Verified Double</b>. Test with a new contact and a previously unsubscribed test contact to check how your Dotdigital account handles confirmation.</span>

Save the form and send a test submission. In Dotdigital, check the contact’s list membership, mapped data, and email subscription status.
