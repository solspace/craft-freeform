# Dotdigital v2 Setup Guide

<span class="note warning"><b>Deprecated contact endpoint.</b> Dotdigital has deprecated the endpoint this option uses to add contacts to lists. For new connections, choose <b>Dotdigital v3</b>. Before switching an existing form, configure v3 separately and test list membership, mapped fields, and email confirmation and resubscription. <a href="https://marketing.developer.dotdigital.com/reference/add-contact-to-address-book">Dotdigital’s endpoint notice</a></span>

## 1. Connect and authorize

1. In Dotdigital, go to **Settings → Access → API users** and select **New user**. Set a password, enable the API user, and save. Copy the generated email address. [Dotdigital’s API user setup](https://marketing.help.dotdigital.com/en/articles/8199489-create-an-api-user)
2. In Craft, open **Freeform → Integrations → Email Marketing → Dotdigital v2**. Enter the generated **API User Email** and the **API User Password**.
3. Set **Email Opt In Type** and **Email Type**. Choose **Verified Double** if you want Dotdigital to send the confirmation email, and choose **HTML** or **Plain Text** for the email format. [Dotdigital’s email confirmation settings](https://marketing.help.dotdigital.com/en/articles/8218533-manage-your-account-settings)
4. Click **Save**, then **Authorize**. **Authorized** confirms that Freeform can connect to the Dotdigital account.

## 2. Map a form

1. In the form builder, open **Integrations** and enable your Dotdigital v2 connection.
2. Select the **Target Email Field** and destination **Mailing List**.
3. If the form should only send contacts who opt in, select an **Opt-in Field**. Freeform skips submissions where the selected field is unchecked or empty.
4. Under **Contact Data**, map the standard or custom Dotdigital fields you want to populate.

Save the form and send a test submission. In Dotdigital, check the contact’s list membership, mapped data, and opt-in status. This option can create a contact or update an existing contact when adding them to the selected list.

## Switching to v3

Recreate the list, email, opt-in, and contact field mappings on the v3 connection. Select **Email Opt In Type** and **Email Type** again if you want v3 to send them. Freeform v3 requests resubscription without a confirmation challenge unless you select **Verified Double**. Test with a new contact and a previously unsubscribed test contact before switching.
