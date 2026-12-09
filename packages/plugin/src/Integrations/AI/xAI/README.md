# xAI

This integration allows you to use [xAI](https://x.ai)'s AI models for processing in form submissions.

Once you enable and configure an AI integration, various AI functionality becomes available in Freeform, including the AI field type. Use it to provide a system prompt with instructions for how the model should process submission data (e.g., categorization, summarization, sentiment analysis, content generation). Specify the exact output format you need.

## Setup Instructions

### 1. Create an API key

In the [xAI Console](https://console.x.ai/), select the team that will run and pay for the integration. Open **API Keys**, create a key, and copy it when it appears. If you restrict the key, make sure it can list models and use Chat Completions with your chosen model. [Grok API quickstart](https://docs.grok.com/developers/quickstart)

### 2. Choose a model

Enter the key in **API Key**, or reference a Craft environment variable such as `$XAI_API_KEY`. Search the **Model** dropdown for a model available to your key. Use **Refresh models** to reload the list, or choose **Other / Custom model ID** to enter the exact ID if it is missing.

Choose a Grok model that supports text through Chat Completions. Start with a faster option for simple tasks and test it against the output you need. [Grok model catalog](https://docs.grok.com/developers/models)

Adjust **Max Tokens** if the output is cut short. An AI field can set its own **Max Tokens Override**.

### 3. Save and verify the connection

Make sure the connection is enabled, then save and click **Verify credentials**. **Authorized** confirms Freeform can reach the provider with the key. Run the workflow below to verify that the selected model can do the work you need.

### 4. Test your workflow

- **Process a submission.** Add an AI field, choose the xAI connection under **AI Integration**, and enter a **System Prompt** and **Fields to Process**. Save the form, submit a test entry, and check the result. [AI field setup](https://docs.solspace.com/craft/freeform/v5/forms/fields/ai/#ai)
- **Create a form.** Open **Forms → Add new form → Create with AI** and select the connection. Generate a small form from a text prompt with Craft’s queue running. The xAI connection supports text prompts in this workflow. [Create with AI](https://docs.solspace.com/craft/freeform/v5/forms/builder/create-with-ai/)

> **Queue processing**
>
> For AI fields on forms that store submissions, enable **Use Queue for AI Processing** in **Freeform → Settings → Queue Processing** so visitors can finish submitting while the AI job runs. [Queue Processing](https://docs.solspace.com/craft/freeform/v5/configuration/settings/queue-processing/#use-queue-for-ai-fields)
>
> If your site relies on Craft’s web queue runner and gets little control panel traffic, activate Form Monitor and turn on **Use Queue Pinging Service** to trigger the queue at regular intervals. [Freeform’s Queue Pinging Service](https://docs.solspace.com/craft/freeform/v5/configuration/settings/queue-processing/#managed-pinger-enabled)

### Check an existing model

Open **Freeform → Integrations** to review **Integration Status**, or open this connection and check the warning beside **Model**. Freeform keeps your saved selection. If the model is retiring or unavailable, choose a supported model, save, and test the workflows using this connection (for example, Create with AI or AI processing on a test submission). The Activity Log records known retirements and model rejections when the corresponding events are enabled. [Provider model updates](https://docs.grok.com/developers/release-notes)
