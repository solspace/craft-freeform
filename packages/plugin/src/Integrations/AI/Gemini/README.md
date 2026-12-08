# Gemini AI

This integration allows you to use [Google Gemini](https://gemini.google.com)'s AI models for processing in form submissions.

Once you enable and configure an AI integration, various AI functionality becomes available in Freeform, including the AI field type. Use it to provide a system prompt with instructions for how the model should process submission data (e.g., categorization, summarization, sentiment analysis, content generation). Specify the exact output format you need.

## Setup Instructions

### 1. Create an API key

Open [API keys in Google AI Studio](https://aistudio.google.com/apikey), choose the Google Cloud project you want to use, and click **Create API key**. New keys from AI Studio use Google’s authorization key type. [Google’s Gemini API key guide](https://aistudio.google.com/docs/api-key)

### 2. Choose a model

Enter the key in **API Key**, or reference a Craft environment variable such as `$GEMINI_API_KEY`. Search the **Model** dropdown for a model available to your key. Use **Refresh models** to reload the list, or choose **Other / Custom model ID** to enter the exact ID if it is missing.

Try `gemini-3.5-flash-lite` for quick classifications or `gemini-3.8-flash` for more involved prompts, if available to your key. A `-latest` alias can change which model handles your requests. [Google’s Gemini model catalog](https://aistudio.google.com/docs/models)

Set **Max Tokens** for the output length and **Temperature** if you want to change how varied the responses are. AI fields can override both.

### 3. Save and verify the connection

Make sure the connection is enabled, then save and click **Verify credentials**. **Authorized** confirms Freeform can reach the provider with the key. Run the workflow below to verify that the selected model can do the work you need.

### 4. Test your workflow

- **Process a submission.** Add an AI field, choose the Gemini connection under **AI Integration**, and enter a **System Prompt** and **Fields to Process**. Save the form, submit a test entry, and check the result. [AI field setup](https://docs.solspace.com/craft/freeform/v5/forms/fields/ai/#ai)
- **Create a form.** Open **Forms → Add new form → Create with AI** and select the connection. Generate a small form with Craft’s queue running. If you plan to use a PDF or image, test with a representative file and a compatible model. [Create with AI](https://docs.solspace.com/craft/freeform/v5/forms/builder/create-with-ai/)

> **Queue processing**
>
> For AI fields on forms that store submissions, enable **Use Queue for AI Processing** in **Freeform → Settings → Queue Processing** so visitors can finish submitting while the AI job runs. [Queue Processing](https://docs.solspace.com/craft/freeform/v5/configuration/settings/queue-processing/#use-queue-for-ai-fields)
>
> If your site relies on Craft’s web queue runner and gets little control panel traffic, activate Form Monitor and turn on **Use Queue Pinging Service** to trigger the queue at regular intervals. [Freeform’s Queue Pinging Service](https://docs.solspace.com/craft/freeform/v5/configuration/settings/queue-processing/#managed-pinger-enabled)

### Check an existing model

Open **Freeform → Integrations** to review **Integration Status**, or open this connection and check the warning beside **Model**. Freeform keeps your saved selection. If the model is retiring or unavailable, choose a supported model, save, and test the workflows using this connection (for example, Create with AI or AI processing on a test submission). The Activity Log records known retirements and model rejections when the corresponding events are enabled. [Provider model updates](https://aistudio.google.com/docs/deprecations)
