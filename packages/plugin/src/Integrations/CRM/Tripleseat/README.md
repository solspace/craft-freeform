# Setup Guide

Freeform Pro creates new leads in [Tripleseat](https://tripleseat.com/) through the Tripleseat Lead API. Use the integration to send contact details, event dates, guest counts, and inquiry notes from your Freeform forms.

## Setup Instructions

### 1. Get your Tripleseat key and IDs

- **Public API Key.** Copy the public key from **Settings → Tripleseat API / Webhooks** in Tripleseat. If you received a Lead API URL, use the value of its `public_key` parameter. [Tripleseat’s public key instructions](https://support.tripleseat.com/hc/en-us/articles/42459363038103-Using-Zapier-with-Tripleseat)
- **Location ID.** Find the numeric ID for the venue that should receive the leads. Tripleseat requires a location ID for accounts with multiple locations.
- **Lead Source ID.** Find the numeric ID of the source to apply to leads from this connection. Leave it blank to omit the source from the request. [Find Tripleseat location and lead source IDs](https://support.tripleseat.com/hc/en-us/articles/205161948-Lead-Form-API-endpoint)

### 2. Save and verify the connection

In Freeform, go to **Integrations → CRM → Tripleseat** and create a connection. Enter the key in **Public API Key** or reference a Craft environment variable such as `$TRIPLESEAT_PUBLIC_KEY`. Enter the **Location ID** and **Lead Source ID** where applicable.

Save and click **Verify credentials**. An **Authorized** status confirms Freeform can read the account’s locations. Submit a test inquiry to verify lead creation separately.

### 3. Map the form fields

Open the form builder’s **Integrations** tab, select your Tripleseat connection, and turn on **Enabled**. Under **Lead Mapping**, map **First Name**, **Last Name**, **Email Address**, and **Phone Number**. Make those fields required on the Freeform form so each inquiry supplies the contact details Tripleseat expects.

Map **Event Date** to a Freeform date field, **Guest Count** to a number or choice field, and **Additional Information** to the field that collects inquiry notes.

- **Guest Count.** Freeform sends the upper end of a range (`100–150` becomes `150`) or the number shown in an open-ended choice (`200+` becomes `200`). It appends the original selection to Tripleseat’s **Additional Information** field, after any mapped notes.
- **Data Collection Consent.** If your Tripleseat account requires consent, map this to a Freeform checkbox that starts unchecked. Use an affirmative checked value such as `yes` (the Freeform default) or `1`. Freeform sends consent only when the submitted value is affirmative. If consent is required for delivery, you can use an integration rule to send only when the checkbox is checked.

Save the form after setting up the mappings.

### 4. Route inquiries from a shared form

If one form serves multiple venues, add a venue field and create a Tripleseat connection for each location that should receive inquiries. Give each connection a distinct name and its venue’s **Location ID**. Connections for locations in the same Tripleseat account can share the public key and, if applicable, the lead source ID.

In the form builder, enable and map each connection. Under **Rules**, turn on **Enable Rules** and add a condition that matches the selected venue. Each connection’s rules are evaluated independently, so a single-select venue field and an exact match for each connection will route each inquiry to one location.

### 5. Verify a test submission

Submit a clearly labeled test inquiry. In Tripleseat, open **Leads** and check the venue, lead source, contact details, event date, and notes. If you mapped a guest-count range, check both the numeric **Guest Count** and the original selection in **Additional Information**. For a shared form, also verify that selecting a different venue skips connections whose rules do not match.

If the lead is missing, check Freeform’s **Activity Log** for an integration error tied to the submission. Review the required contact mappings, location and source IDs, venue rule, and consent checkbox setting.

---

<small>Need more from this integration? Solspace offers [custom software development services](https://docs.solspace.com/support/custom-development/).</small>
