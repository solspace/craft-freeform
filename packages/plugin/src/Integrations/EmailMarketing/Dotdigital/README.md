# Dotdigital v2 Setup Guide

<span class="note warning"><b>Deprecated contact endpoint.</b> Dotdigital has deprecated the endpoint this option uses to add contacts to lists. For new connections, choose <b>Dotdigital v3</b>. Before switching an existing form, configure v3 separately and test list membership, mapped fields, and email confirmation and resubscription. <a href="https://marketing.developer.dotdigital.com/reference/add-contact-to-address-book">Dotdigital’s endpoint notice</a></span>

<h2 id="switch-existing-connection">Switch an existing connection to Dotdigital v3</h2>

1. Open **Dotdigital v3** from the warning. Set up a separate connection using its **Show Instructions** guide, then save and click **Verify credentials**. Keep v2 enabled on your live forms while you test.
2. On a QA copy of each form, enable only v3. Recreate the target email, mailing list, opt-in field, and contact data mappings. Review **Email Opt In Type** and **Email Type** on the connection and any form overrides. In Freeform 5.19.1 and later, v3 sends each of those settings you select and omits any left blank.
3. Test with a new contact and a previously unsubscribed test contact. Verify list membership, mapped data, and confirmation behavior. Choose **Verified Double** to let Dotdigital request confirmation when resubscribing. For other selections, including a blank opt-in type, Freeform requests resubscription without a confirmation challenge.
4. After testing, apply the verified v3 settings to the live form, disable v2 for that form, and save both changes together. Keep the v2 connection available until all forms using it have switched.

## 1. Connect and authorize

1. In Dotdigital Marketing, go to **Settings → Access → API users** and select **New user**. Set a password, enable the API user, and save. Copy the generated email address. [Dotdigital’s API user setup](https://marketing.help.dotdigital.com/en/articles/8199489-create-an-api-user)
2. In Craft, open **Freeform → Integrations → Email Marketing → Dotdigital v2**. Enter the generated **API User Email** and the **API User Password**.
3. Set **Email Opt In Type** and **Email Type**. Choose **Verified Double** if you want Dotdigital to send the confirmation email, and choose **HTML** or **Plain Text** for the email format. [Dotdigital’s email confirmation settings](https://marketing.help.dotdigital.com/en/articles/8218533-manage-your-account-settings)
4. Click **Save**, then **Verify credentials**. **Authorized** confirms that Freeform can connect to the Dotdigital account.

## 2. Map a form

1. In the form builder, open **Integrations** and enable your Dotdigital v2 connection.
2. Select the **Target Email Field** and destination **Mailing List**.
3. If the form should only send contacts who opt in, select an **Opt-in Field**. Freeform skips submissions where the selected field is unchecked or empty.
4. Under **Contact Data**, map the standard or custom Dotdigital fields you want to populate.

Save the form and send a test submission. In Dotdigital, check the contact’s list membership, mapped data, and opt-in status. This option can create a contact or update an existing contact when adding them to the selected list.
