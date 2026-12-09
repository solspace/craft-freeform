# Setup Guide

Connect [MailerLite](https://www.mailerlite.com) to add or update subscribers by email and add them to a group. Freeform uses the newer MailerLite API. MailerLite Classic uses a separate API.

## Setup Instructions

### 1. Create an API token

In MailerLite, go to **Integrations → MailerLite API**, click **Use** next to **API**, and choose **Generate new token**. Name the token, choose any IP restrictions, and copy it when MailerLite displays it. Create the group and any custom subscriber fields you want to use. [MailerLite’s API token guide](https://www.mailerlite.com/help/where-to-find-the-mailerlite-api-key-groupid-and-documentation)

### 2. Save and verify the connection

Enter the token in **API Key**, or reference a Craft environment variable such as `$MAILERLITE_API_KEY`. Save and click **Verify credentials**. If the token uses an IP allowlist, include your Craft server’s outbound IP address.

### 3. Configure the form

In the form builder’s **Integrations** tab, enable the MailerLite connection. Set **Target Email Field** and select the destination MailerLite **group** under **Mailing List**.

For a checkbox-based signup, select the checkbox under **Opt-in Field**. Freeform sends nothing to MailerLite when the checkbox is unchecked. If you leave **Opt-in Field** blank, submissions that pass the integration rules are eligible.

Map the **Subscriber Fields** you want to send and save the form. Refresh the available lists or fields in Freeform after adding groups or custom fields in MailerLite.

### 4. Test the connection

Submit a new address to a test group and check the group membership, mapped fields, and subscriber status. Submit again with the same address and a changed value to verify the update. If you configured an opt-in checkbox, test an unchecked submission as well.

## Behavior

- **Group membership and field updates.** MailerLite matches the email address and adds the selected group alongside existing memberships. Freeform leaves unmapped fields and blank mapped values unchanged and preserves zero.
- **Field formats.** Freeform supports standard and custom text, number, and date fields. Multiple selections mapped to text are joined with commas. Use a dot for decimal values. Freeform formats Date & Time fields as `YYYY-MM-DD` for MailerLite date fields. Supply the same format in text or custom mappings.
- **Double opt-in.** In MailerLite, go to **Account settings → Subscribe settings → Double opt-in for API and integrations** to require confirmation for API signups. When it’s enabled, verify that a new test subscriber starts as **Unconfirmed** and becomes **Active** after confirming. [MailerLite’s double opt-in guide](https://www.mailerlite.com/help/how-to-use-double-opt-in-when-collecting-subscribers)
- **Existing inactive subscribers.** Freeform leaves subscription status and resubscription to MailerLite. MailerLite documents an HTTP `422` response for the upsert Freeform sends when the address is already unsubscribed, bounced, or marked as junk. Check the Freeform integration log and the subscriber’s MailerLite status if a signup looks missing. [MailerLite subscriber API](https://developers.mailerlite.com/api/subscribers#reactivating-subscribers)

## API Reference

- [Authentication and API versioning](https://developers.mailerlite.com/getting-started)
- [Subscriber upserts](https://developers.mailerlite.com/api/subscribers)
- [Groups](https://developers.mailerlite.com/api/groups)
- [Subscriber fields](https://developers.mailerlite.com/api/fields)
