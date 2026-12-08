# ActiveCampaign Email Marketing setup

Use **ActiveCampaign under Email Marketing** to subscribe contacts to a mailing list and apply contact tags. This connection uses the ActiveCampaign v3 API.

## Connect ActiveCampaign

In ActiveCampaign, go to **Settings → Developer** and copy the **API URL** and **API Key**. In Freeform, paste the key into **API Token** and copy the API URL as shown in ActiveCampaign. Save the connection and click **Verify credentials**. [Find your API credentials in ActiveCampaign](https://help.activecampaign.com/hc/en-us/articles/207317590-Getting-started-with-the-API).

### Configure the form

1. In the form builder’s **Integrations** tab, enable the Email Marketing connection.
2. Choose the **Target Email Field** and destination **Mailing List**. To send only opted-in submissions, select an **Opt-in Field**. Freeform skips submissions when that field is unchecked.
3. Under **Custom Fields**, map contact details such as name and phone, any custom fields you need, and **Tags** if applicable. Save the form.

Freeform matches contacts by email, updates their mapped details, and sets their membership in the selected list to active.

### Map contact tags

Map **Tags** to a choice field for submitter-selected tags or a hidden field for fixed tags. Freeform uses the option values from choice fields. To supply multiple names in one value, separate them with semicolons, for example `newsletter;events`. Freeform applies the tags and creates missing tags as needed.

### Test the connection

Submit to a designated test list. Verify the contact’s list status, mapped fields, and tags. Submit again with the same email and a changed field value to confirm it updates the existing contact. If you selected an **Opt-in Field**, also test an unchecked submission.

---

<small>Do you need more from this integration? Is the integration you're looking for not here? Solspace offers [custom software development services](https://docs.solspace.com/support/custom-development/) to build any feature or change you need.</small>
