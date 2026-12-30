# Setup Guide

This guide assumes you already have an endpoint to submit to.

## Setup Instructions

### 1. Enable POST Forwarding inside Freeform

- If you'd like POST Forwarding to be enabled for all forms by default, toggle on the **Enabled by default** setting.
- Enter the URL where the POST request should be sent to in the **URL** field. 
- Provide a keyword or phrase Freeform should check for in the output of the external POST URL to know if and when there's an error to log, e.g. `error` or `an error occurred`, etc.
- Click the **Save** button.

### 2. Configure the Form
To use this integration on your form(s), you'll need to configure each form individually. If you toggled on the **Enabled by default** setting in the Freeform Settings, it will automatically be ON for all forms. You can disable them for each form as necessary.

- Visit the form inside the form builder.
- Click on the **Integrations** tab.
- Click on **POST Forwarding** in the list of available integrations.
- On the right side of the page:
    - Enable (or disable) the integration.
    - Adjust any of the settings as needed.
- Save the form.

### Forwarding destinations

Use a fixed public HTTP or HTTPS destination, such as `https://crm.example.com/leads/{{ submission.id }}`. The path and query string can use `form` and `submission` Twig variables. Use the final receiving URL so delivery does not depend on a redirect.

Existing forwarding setups keep their destination behavior on upgrade. Admins can review them in **Freeform → Settings → Security Checkup**. Turn off **Allow advanced forwarding destinations** after confirming the form uses a fixed public destination. If a trusted integration needs a private destination or uses Twig to choose the host, the administrator can enable the setting for that form.

---

<small>Do you need more from this integration? Is the integration you're looking for not here? Solspace offers [custom software development services](https://docs.solspace.com/support/custom-development/) to build any feature or change you need.</small>
