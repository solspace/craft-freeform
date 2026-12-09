# Dotdigital v3 Setup Guide

Choose Dotdigital v3 for new connections. Freeform adds or updates contacts by email and adds them to the selected list.

## 1. Create an API user

In [Dotdigital Marketing](https://login.dotdigital.com), open the account menu and go to **Settings → Access → API users**. Select **New user**, set a password, enable the user, and save. Copy the generated email address. You’ll need to be the account owner or have **Can manage account** permission. [Dotdigital’s API user setup](https://marketing.help.dotdigital.com/en/articles/8199489-create-an-api-user)

## 2. Save and verify the connection

Enter the generated email address in **API User Email** and the password you set in **API User Password**. Save and click **Verify credentials**.

Freeform uses v3 for contact writes and v2 for account information, lists, and contact field discovery. **Authorized** confirms account access. A test submission verifies contact delivery. [Dotdigital’s API version guide](https://marketing.developer.dotdigital.com/docs/getting-started-with-the-api)

## 3. Map the form and choose opt-in settings

In the form builder’s **Integrations** tab, enable your v3 connection. Choose the **Target Email Field** and **Mailing List**. If the form uses a signup checkbox, select it under **Opt-in Field**. Freeform skips submissions with that checkbox unchecked. Under **Contact Data**, map the Dotdigital fields you want to populate, then save the form.

Set **Email Opt In Type** and **Email Type** on the connection or override them on the form.

> **Opt-in and resubscription**
>
> In Freeform 5.19.1 and later, v3 sends each selected setting and omits any you leave blank. Choose **Verified Double** to let Dotdigital apply its confirmation rules when resubscribing a contact. For other selections, including a blank opt-in type, Freeform requests resubscription without a confirmation challenge.

## 4. Test with a separate list

Submit a new address, then submit the same address with a changed mapped value and a blank mapped field. In Dotdigital, confirm that the same contact is updated, belongs to the list, and keeps its existing value for the blank field. If you mapped an **Opt-in Field**, test an unchecked submission. If you use **Verified Double** or expect to resubscribe contacts, test a previously unsubscribed address and check the confirmation and subscription status in Dotdigital. [Dotdigital contact import](https://marketing.developer.dotdigital.com/reference/importcontact)

## Switch from Dotdigital v2 to v3

Switch in Freeform 5 before upgrading to Freeform 6.

Dotdigital has deprecated the endpoint the v2 connector uses to add contacts to lists. [Dotdigital’s endpoint notice](https://marketing.developer.dotdigital.com/reference/add-contact-to-address-book)

1. Add and verify a separate v3 connection. Record the v2 settings and each form’s email field, mailing list, opt-in field, and contact mappings.
2. On a test copy of the form, enable only v3 and recreate the settings. Test a new and a previously unsubscribed contact, checking list membership, mapped values, and confirmation behavior.
3. Apply the verified settings to the live form. Enable v3 and disable v2 in the same save. Verify a live-form submission before switching the next form.
