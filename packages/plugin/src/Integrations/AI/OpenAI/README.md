# OpenAI

This integration allows you to use [OpenAI](https://openai.com)'s AI models for processing in form submissions.

Once you enable and configure an AI integration, various AI functionality becomes available in Freeform, including the AI field type. Use it to provide a system prompt with instructions for how the model should process submission data (e.g., categorization, summarization, sentiment analysis, content generation). Specify the exact output format you need.

## Setup Instructions

### 1. Create an API key

In the [OpenAI API platform](https://platform.openai.com/api-keys), select the project you want Freeform to use and choose **Create new secret key**. Copy the key when it appears. ChatGPT users also need a key from the API platform to connect Freeform. [OpenAI’s project and key guide](https://help.openai.com/en/articles/9186755-managing-projects-in-the-api-platform)

### 2. Choose a model

Enter the key in **API Key**, or reference a Craft environment variable such as `$OPENAI_API_KEY`. Search the **Model** dropdown for a model available to your key. Use **Refresh models** to reload the list, or choose **Other / Custom model ID** to enter the exact ID if it is missing.

For simple tasks such as classifying submissions, try `gpt-6-luna` if your key can access it. Compare output quality and response time before moving to a larger model. [OpenAI’s model catalog](https://developers.openai.com/api/docs/models)

#### Reasoning Effort and Max Tokens

- **Reasoning Effort.** Start with **Model default** to use the model’s default. Freeform offers **Low**, **Medium**, **High**, **Extra high**, and **Maximum**. Choose an override supported by your model. Lower effort can speed up simple AI-field tasks. Higher effort can help with complex form generation and may take longer or use more tokens. [OpenAI’s reasoning guide](https://developers.openai.com/api/docs/guides/reasoning#reasoning-effort)
- **Max Tokens.** This limit covers both reasoning and generated output. If form generation is cut short, increase the limit or try generating a smaller section. For a single AI field, use **Max Tokens Override** to change its limit.

### 3. Save and verify the connection

Make sure the connection is enabled, then save and click **Verify credentials**. **Authorized** confirms Freeform can reach the provider with the key. Run the workflow below to verify that the selected model can do the work you need.

### 4. Test your workflow

- **Process a submission.** Add an AI field, choose the OpenAI connection under **AI Integration**, and enter a **System Prompt** and **Fields to Process**. Save the form, submit a test entry, and check the result. [AI field setup](https://docs.solspace.com/craft/freeform/v5/forms/fields/ai/#ai)
- **Create a form.** Open **Forms → Add new form → Create with AI** and select the connection. Generate a small form. If you plan to use a PDF or image, test with a representative file and a compatible model. Compatible OpenAI models can use resumable background generation. Other models follow the Craft queue path. [Create with AI](https://docs.solspace.com/craft/freeform/v5/forms/builder/create-with-ai/)

> **Queue processing**
>
> For AI fields on forms that store submissions, enable **Use Queue for AI Processing** in **Freeform → Settings → Queue Processing** so visitors can finish submitting while the AI job runs. [Queue Processing](https://docs.solspace.com/craft/freeform/v5/configuration/settings/queue-processing/#use-queue-for-ai-fields)
>
> If your site relies on Craft’s web queue runner and gets little control panel traffic, activate Form Monitor and turn on **Use Queue Pinging Service** to trigger the queue at regular intervals. [Freeform’s Queue Pinging Service](https://docs.solspace.com/craft/freeform/v5/configuration/settings/queue-processing/#managed-pinger-enabled)

### Check an existing model

Open **Freeform → Integrations** to review **Integration Status**, or open this connection and check the warning beside **Model**. Freeform keeps your saved selection. If the model is retiring or unavailable, choose a supported model, save, and test the workflows using this connection (for example, Create with AI or AI processing on a test submission). The Activity Log records known retirements and model rejections when the corresponding events are enabled. [Provider model updates](https://developers.openai.com/api/docs/deprecations)

### Create with AI
Compatible OpenAI models use the Responses API in background mode. Freeform submits the reference once and saves its response ID, then retrieves progress through short requests. You do not need to run a Craft queue listener for this OpenAI generation path. Older models and other providers retain their existing queue behavior.

You can close the dialog and reopen **Create with AI** in the same browser to resume. OpenAI continues working while the dialog is closed; Freeform retrieves and saves the completed form when you return. Completion shows an **Open form** button; it never redirects you automatically or interrupts another form you are editing. Reopen within one hour. This does not require a webhook or an always-running worker.

Only an opaque Freeform request identifier and its start time are saved in browser storage. The elapsed timer includes waiting and time spent with the dialog closed, and stops when Freeform confirms completion or failure. It measures time since submission, rather than OpenAI processing time alone. Reference files and the provider response ID are held in encrypted, temporary server storage. Background requests use `store: true` so the result remains retrievable beyond OpenAI's short default polling window; OpenAI's account-specific data retention rules still apply. See [OpenAI background mode](https://developers.openai.com/api/docs/guides/background).

Freeform imports only a complete, valid response. If the output allowance is exhausted, increase **Max Tokens** or try a smaller section. A connection failure during the initial submission may leave its outcome unknown; Freeform does not automatically submit it again. Check progress and the Forms list before starting another request.
