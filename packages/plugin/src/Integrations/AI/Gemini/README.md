# Gemini AI

This integration allows you to use [Google Gemini](https://gemini.google.com)'s AI models for processing in form submissions.

Once you enable and configure an AI integration, various AI functionality becomes available in Freeform, including the AI field type. Use it to provide a system prompt with instructions for how the model should process submission data (e.g., categorization, summarization, sentiment analysis, content generation). Specify the exact output format you need.

## Setup Instructions

### 1. Create & get API Key from Gemini

Visit the [Google AI Studio](https://aistudio.google.com/app/apikey) site to get your API key.

### 2. Configure the Integration

- Copy and paste your API key into the integration in Freeform.
- Select the AI model you want to use. The default is `gemini-3.5-flash-lite`.
  - After entering an API key, search the models available to that key. A verified `-latest` alias may also be offered; it can point to a newer model later. Use **Other / Custom model ID** if your model is not listed.
  - When choosing a model, consider that AI processing can potentially hold up form submission processing for the user submitting the form, so try to choose a more light-weight model.
  - Model IDs change over time. Confirm the current ID in [Google AI Studio](https://aistudio.google.com/) / Gemini API docs before saving. Invalid IDs return `404`; temporary capacity issues return `503`.
- Configure the Max Tokens and Temperature settings. These can be overrided per form.
- Click the **Save** button.

#### Recommended Models

- ⚡ `gemini-3.5-flash-lite` — fast + cheap
  - Most workloads
- ⚖️ `gemini-3.5-flash` — balanced
  - Most general-purpose workloads
- 🧠 `gemini-3.1-pro-preview` — smartest
  - Hard reasoning / planning


### Check an existing model

Open **Freeform → Integrations** to review **Integration Status**, or open this connection and check the warning beside **Model**. Freeform keeps your saved selection. If the model is retiring or unavailable, choose a supported model, save, and test the workflows using this connection (for example, Create with AI or AI processing on a test submission). The Activity Log records known retirements and model rejections when the corresponding events are enabled. [Provider model updates](https://aistudio.google.com/docs/deprecations)

### 3. Authorize the Integration

- After the integration is saved, you will see an **Verify credentials** button appear.
- Click the **Verify credentials** button.
- If authorized successfully, you'll see a green _Authorized_ status at the top beside the integration name.

### 4. Configure the Form

To use this integration on your form(s), you'll need to configure each form individually.

- Visit the form inside the form builder.
- Click on the **Integrations** tab.
- Click on **Gemini** in the list of available integrations.
- On the right side of the page:
  - Enable the integration.
