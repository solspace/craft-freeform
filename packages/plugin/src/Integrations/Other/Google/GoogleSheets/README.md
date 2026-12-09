# Setup Guide

Freeform adds submissions to Google Sheets as new rows using the Google Sheets API v4 and OAuth.

## Setup Instructions

### 1. Copy the callback URL from Freeform

Copy the **OAuth Callback URL**. Use the URL shown on the environment you plan to authorize.

### 2. Set up Google Cloud OAuth

1. In [Google Cloud Console](https://console.cloud.google.com/apis/dashboard/), create or select a project and enable the **Google Sheets API**.
2. In **Google Auth Platform**, set up **Branding** and **Audience**. Use **Internal** if the project belongs to a Google Workspace organization and only its members will authorize the connection. For an **External** app in **Testing**, add the Google account you will use under **Test users**.
3. For an **External** app, go to **Data Access → Add or Remove Scopes** and add `https://www.googleapis.com/auth/spreadsheets`. For an **Internal** app, you can skip this step. Freeform requests the scope when you authorize the connection.
4. Under **Clients**, create a **Web application** client. In **Authorized redirect URIs**, add the exact **OAuth Callback URL** from Freeform. Copy the **Client ID** and **Client Secret**.

[Configure Google’s OAuth consent screen](https://developers.google.com/workspace/guides/configure-oauth-consent)

### 3. Authorize the connection

Enter the **Client ID** and **Client Secret** in Freeform, save, and click **Authorize**. At Google’s consent prompt, sign in with an account that can edit the destination spreadsheet and grant access. Freeform shows **Authorized** when the connection succeeds.

### 4. Map and test the form

In the form builder’s **Integrations** tab, enable **Google Sheets**. Copy the **Google Sheets Spreadsheet ID** from between `/d/` and the next slash in the spreadsheet URL. Choose the destination tab in **Sheet** and map the Freeform fields to column letters such as **A**, **B**, and **C**.

If the data table starts below title or notes rows, set **Row Offset** to skip those rows. For example, an offset of `3` starts the table search on row 4. Save the form, submit a test entry, and confirm the values land in the expected tab and columns.

## Row and formula settings

Google finds the data table within the mapped columns and appends after it. **Insert New Row** inserts a row and shifts rows below it down. **Use Next Row** writes directly after the detected table and can replace cells at that destination. [Google Sheets append behavior](https://developers.google.com/workspace/sheets/api/reference/rest/v4/spreadsheets.values/append)

Leave **Allow Submitted Formulas** off for public forms. Freeform treats formula-like values as text with this setting off. Google Sheets can still interpret other submitted values as dates or numbers.

## Troubleshooting

- **Google reports a redirect URI mismatch:** Match the entire **OAuth Callback URL** in Google Cloud, including the scheme, host, and path. When moving to production, add the production callback and authorize from the production control panel.
- **An External connection stops working after a week:** Google expires refresh tokens after seven days while the OAuth app is in **Testing**. For an ongoing connection, use an eligible **Internal** app or publish the **External** app and complete any required Google verification. Then reauthorize in Freeform. [Google’s refresh token expiration rules](https://developers.google.com/identity/protocols/oauth2#expiration)
- **Freeform shows Authorized but the row is missing:** Verify that the Google account used to authorize can edit the spreadsheet. Check the spreadsheet ID, selected tab, and column mappings, then review the Freeform logs for the Google API response.

---

<small>Do you need more from this integration? Is the integration you're looking for not here? Solspace offers [custom software development services](https://docs.solspace.com/support/custom-development/) to build any feature or change you need.</small>
