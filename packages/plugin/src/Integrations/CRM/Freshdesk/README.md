# Setup Guide

Freeform creates support tickets through the Freshdesk v2 API. Each mapped submission creates a new ticket. When you map the requester’s email, Freshdesk uses the matching contact or creates one if the address is new.

## Setup Instructions

### 1. Get a Freshdesk API key

In Freshdesk, open your profile menu, select **Profile Settings → View API key**, and complete the verification prompt. Copy the key from a verified agent whose role can view and create tickets and read ticket fields. [Find your Freshdesk API key](https://support.freshdesk.com/support/solutions/articles/215517-how-to-find-your-api-key-)

### 2. Save and verify the connection

Paste the key into **API Key** and enter your Freshdesk account URL in **Domain**, for example `https://yourcompany.freshdesk.com`.

Set any ticket defaults you want to use when the form doesn’t supply a value. Freeform uses **Open** (`2`) for status, **Low** (`1`) for priority, and **Portal** (`2`) for source when those defaults are left unset. **Default Type** is optional. [Freshdesk ticket properties](https://developers.freshdesk.com/api/#ticket_properties)

Save the connection and click **Verify credentials**. An **Authorized** status confirms the key can read tickets. If ticket fields don’t appear in the form builder, check whether the agent’s role can also read ticket fields.

### 3. Configure the form

In the form builder’s **Integrations** tab, enable **Freshdesk** and turn on **Map to Ticket**. Map **Email**, **Subject**, and **Description** for a typical support form. Map any other fields your helpdesk requires, then save the form.

Freeform supports standard ticket fields and custom text, paragraph, dropdown, decimal, number, date, checkbox, and dependent fields.

### 4. Verify a test submission

Submit the form and open the new ticket in Freshdesk. Check the requester, mapped fields, and ticket defaults. If the ticket is missing, check Freeform’s error log for the Freshdesk response.

---

<small>Do you need more from this integration? Is the integration you're looking for not here? Solspace offers [custom software development services](https://docs.solspace.com/support/custom-development/) to build any feature or change you need.</small>
