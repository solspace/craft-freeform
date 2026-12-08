# SolspaceAI Integration

Use SolspaceAI to create forms, process submissions with AI fields, or screen submissions for spam. Freeform Pro includes **1,000 starter credits**. SolspaceAI uses your Freeform license and chooses the model for you.

## Requirements

- Freeform Pro 5.15+ (trial, licensed, or expired)

## Setup Instructions

### 1. Enable SolspaceAI

Confirm **Contact Email** and **Site URL**, enable the integration, and save.

### 2. Authorize and check your credits

Click **Authorize**. Freeform uses your Freeform Pro license to connect to SolspaceAI and shows **Authorized** when it succeeds. SolspaceAI selects the model and handles API credentials for you. Open **Freeform → Settings → SolspaceAI** to confirm your credit balance.

### 3. Test your workflow

- **Process a submission.** Add an AI field, select **SolspaceAI** under **AI Integration**, and set the **System Prompt** and **Fields to Process**. Save, submit a test entry, and check the result. [AI field setup](https://docs.solspace.com/craft/freeform/v5/forms/fields/ai/#ai)
- **Create a form.** Open **Forms → Add new form → Create with AI**, select **SolspaceAI**, and generate a small form with Craft’s queue running. In Freeform 5.17+, you can also test a PDF, PNG, or JPEG reference. Reference size and page count affect credit usage. [Create Forms with AI](https://docs.solspace.com/craft/freeform/v5/forms/builder/create-with-ai/)
- **Check for spam.** Enable **AI Spam Analysis** on the form and choose **SolspaceAI** as its AI integration. Test the prompt on a sample submission. [AI Spam Analysis setup](https://docs.solspace.com/craft/freeform/v5/integrations/ai-spam-analysis/)

> **Queue processing**
>
> For AI fields on forms that store submissions, turn on **Use Queue for AI Processing** under **Freeform → Settings → Queue Processing**. Visitors can finish submitting while the AI job runs. **Create with AI** also needs a working Craft queue runner. [Queue Processing](https://docs.solspace.com/craft/freeform/v5/configuration/settings/queue-processing/#use-queue-for-ai-fields)
>
> If your site relies on Craft’s web queue runner and gets little control-panel traffic, activate [Form Monitor](https://docs.solspace.com/craft/freeform/v5/monitoring/) and enable **Use Queue Pinging Service** under **Queue Processing**. Form Monitor triggers the queue at regular intervals. [Queue Pinging Service](https://docs.solspace.com/craft/freeform/v5/configuration/settings/queue-processing/#managed-pinger-enabled)

## Credit Bundles

<span class="note tip">Every **Pro** license includes a free trial of 1,000 credits with no account setup, credit card, or extra steps required.</span>


| Tier Name    | Description                        | Credits     | Cost (USD) | Cost / Credit | Cost / 1,000 Credits |
| ------------ | ---------------------------------- | -----------:| ----------:| -------------:| --------------------:|
| **Starter**  | Get started with AI form tasks.    | **5,000**   |      $5    |   $0.00100    |        $1.00         |
| **Build**    | Support everyday AI workflows.     | **30,000**  |     $19    |   $0.00063    |        $0.63         |
| **Grow**     | Process submissions with AI.       | **100,000** |     $49    |   $0.00049    |        $0.49         |
| **Scale**    | Expand AI automation across forms. | **325,000** |     $99    |   $0.00030    |        $0.30         |
| **Maximize** | High-volume AI processing.         | **850,000** |    $199    |   $0.00023    |        $0.23         |

## Usage Examples

Here are some examples of how credits are used for AI requests within Freeform using **SolspaceAI**:

| Activity                                                                                                    | Estimated Credits |
| ----------------------------------------------------------------------------------------------------------- | -----------------:|
| [Generating a form from a text prompt](https://docs.solspace.com/craft/freeform/v5/forms/builder/create-with-ai/)         | **6-10** credits* |
| [AI spam analysis per submission reviewed](https://docs.solspace.com/craft/freeform/v5/integrations/ai-spam-analysis/)                            | **1** credit*     |
| [Categorize submission data through AI Field](https://docs.solspace.com/craft/freeform/v5/forms/fields/ai/#ai) | **1** credit*     |
| [Summarize submission data through AI Field](https://docs.solspace.com/craft/freeform/v5/forms/fields/ai/#ai)  | **1-3** credits*  |

<small>_*Estimated credit usage. Results may vary._</small>

## SolspaceAI Dashboard

Open **Freeform → Settings → SolspaceAI** to check credit usage or purchase another credit bundle.
