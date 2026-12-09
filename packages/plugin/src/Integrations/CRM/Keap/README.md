# Setup Guide

Connect Freeform to [Keap](https://www.keap.com) to create contacts and optionally assign tags. This integration uses OAuth 2.0 and the Keap REST API v2.

## Connect your account

1. Copy the **OAuth 2.0 Return URI** shown in Freeform. Use the HTTPS URL for the site you want to authorize.
2. In the [Keap Developer Portal](https://keys.developer.keap.com/), create or open a developer app, enable **Keap REST APIs**, and set the app's callback URL to the exact return URI from Freeform.
3. Copy the app's **Key** and **Secret** into Freeform's **Client ID** and **Client Secret** fields.
4. Save the integration, click **Authorize**, then sign in to Keap and grant access.

When moving from development to production, register the production callback URL and authorize from the production site.

## Map and test the form

1. In the form builder, open **Integrations → Keap** and enable the integration.
2. Turn on **Map to Contacts** and map **First Name**, **Last Name**, and any other standard or custom contact fields. If you map a company name, Freeform looks up the company or creates it.
3. To apply tags to the contact, also turn on **Map to Tags** and map the field that supplies the tag names.
4. Save the form and submit a test entry. Check the contact, any mapped company, and tags in Keap.

When mapping **Billing Address: Region Code** (such as `CA-MB`), also map **Billing Address: Country Code** using a three-letter code (such as `CAN`).

Freeform sends a create-contact request for each eligible submission. Test repeat submissions in your Keap account before relying on email matching to update a contact.
