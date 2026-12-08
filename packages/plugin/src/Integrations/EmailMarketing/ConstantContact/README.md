# Setup Guide

Connect [Constant Contact](https://www.constantcontact.com) to create or update contacts from Freeform submissions and add them to a mailing list.

## Compatibility

Freeform uses OAuth 2.0 and the Constant Contact v3 API. Under **Contact Fields**, map standard details such as name, company, phone, and address, along with custom fields you’ve created in Constant Contact.

## Duplicate Check & Update

Freeform matches contacts by email address. A repeat signup updates the existing contact with the mapped details sent in the request.

## Setup Instructions

<VerticalStepWrapper>
### Copy the Freeform callback URL

Copy the **OAuth 2.0 Return URI** shown in this integration. Use the URL from the Craft environment you want to connect.

</StepMarkdown>
### Register an application in Constant Contact

1. Open [My Applications](https://app.constantcontact.com/pages/dma/portal/) and select **New Application**.
2. Name the app, choose **Authorization Code Flow and Implicit Flow** as the OAuth2 option and **Rotating Refresh Tokens** as the refresh token type, then select **Create**. Freeform uses the authorization code flow.
3. Edit the app and add the exact Freeform callback URL as a **Redirect URI**. Save the app, copy its **API Key**, and select **Generate Client Secret**. Copy the secret when it appears. Constant Contact displays it only once. [Constant Contact’s app setup guide](https://developer.constantcontact.com/api_guide/getting-started/getting-started)

</StepMarkdown>
### Save the connection

In Freeform, enter the Constant Contact **API Key** as **Client ID** and its **Client Secret** as **Client Secret**. Click **Save**.

</StepMarkdown>
### Authorize the connection

Click **Authorize**, sign in as the Constant Contact user who registered the app for the initial authorization, and select **Allow Access**. Freeform checks that it can retrieve at least one contact list. If none appear, create a contact list in Constant Contact and check the connection again.

</StepMarkdown>
### Configure the Form

Open the form in the builder and enable **Constant Contact** in the **Integrations** tab.

1. Choose the **Target Email Field** and the destination **Mailing List**.
2. Select a consent checkbox as the **Opt-in Field**. Freeform skips submissions where the selected field is unchecked.
3. Map **Contact Fields** and save the form.

</StepMarkdown>
<span class="note warning"><b>Collect consent before sending contacts.</b> Constant Contact’s signup endpoint can restore email permission for a previously unsubscribed contact. Use an opt-in field on forms that collect marketing consent. If **Confirmed Opt-In** is enabled in Constant Contact, new contacts may be pending until they confirm. <a href="https://developer.constantcontact.com/api_guide/contacts_create_or_update.html">Constant Contact’s signup behavior</a></span>

## Test the Connection

Submit to a designated test list. Verify the contact’s list membership, mapped values, and subscription status. Submit the same test email again with a changed mapped value and confirm the existing contact is updated. If you use an opt-in field, also submit with the checkbox unchecked and verify no contact is sent.

When moving to production, register the exact callback URL shown in production and authorize from that environment.

---

<small>Do you need more from this integration? Is the integration you're looking for not here? Solspace offers [custom software development services](https://docs.solspace.com/support/custom-development/) to build any feature or change you need.</small>
