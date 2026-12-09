# AI Spam Analysis

AI Spam Analysis sends selected submission fields to a configured AI provider. Review flagged entries and the model’s explanation in the submission details.

## Setup Instructions

### 1. Connect an AI provider

Authorize [SolspaceAI](https://docs.solspace.com/craft/freeform/v5/integrations/solspace-ai/) or configure a [third-party AI integration](https://docs.solspace.com/craft/freeform/v5/integrations/#ai). Then save this integration once to make it available in the form builder.

### 2. Enable analysis on the form

Open **Integrations → AI Spam Analysis** in the form builder and enable it. Select the provider under **AI Integration** and choose which values to send under **Fields to Analyze**. For a contact form, start with the message and add other fields only if they help distinguish spam. **Include Field Labels** gives the model context for each value.

Leave **System Prompt** blank to use Freeform’s default, or describe what to flag and what to allow. For example:

> Flag unsolicited sales pitches and unrelated links. Allow requests for a quote, including messages that mention a product or include a relevant reference link.

### 3. Choose when submission actions run

**Wait for Analysis Before Processing Submission Actions** is on by default for new setups. Keep it on if Freeform should hold its notifications, webhooks, and other built-in actions until a submission passes the check. Turn it off if those actions should run immediately and you’re comfortable with a submission being flagged afterward. With submission storage off, keep **Wait for Analysis Before Processing Submission Actions** enabled so analysis can run during the submission request.

> **Queue processing**
>
> For forms that store submissions, turn on **Use Queue for AI Processing** under **Freeform → Settings → Queue Processing** to run the analysis in Craft’s queue. With the wait setting on, Freeform releases held actions for submissions that pass the check. If the queue stops or backs up, those actions stay pending until analysis runs. [Queue Processing](https://docs.solspace.com/craft/freeform/v5/configuration/settings/queue-processing/#use-queue-for-ai-fields)
>
> If your site relies on Craft’s web queue runner and gets little control-panel traffic, activate Form Monitor and enable **Use Queue Pinging Service** to trigger the queue at regular intervals. [Queue Pinging Service](https://docs.solspace.com/craft/freeform/v5/configuration/settings/queue-processing/#managed-pinger-enabled)

### 4. Test a legitimate and a spam submission

Save the form, then submit a legitimate message and a clearly promotional message. Test while signed out if [logged-in users bypass spam checks](https://docs.solspace.com/craft/freeform/v5/configuration/settings/spam-protection/#bypass-spam-check-on-logged-in-users). If you enabled queue processing, let the queue run before checking results.

Check the flagged submission’s **Spam Reason**. Confirm the legitimate entry reached its configured actions. With **Wait for Analysis Before Processing Submission Actions** on, confirm the flagged entry skipped them.

## Additional settings

Set the model and token limit in the selected AI integration. **Display Errors** shows the visitor the spam reason when the check runs during the submission request. Queued analysis records the result on the stored submission.

## Submission timing notes

Existing forms keep their saved wait setting.

- **Custom submission listeners.** The wait setting holds Freeform’s built-in actions, including notifications, webhooks, CRM and element integrations, and POST forwarding. Custom code listening to `Form::EVENT_AFTER_SUBMIT` can still run before analysis finishes.
- **Payment forms.** Test payment completion and confirm that the expected actions run once. This matters for flows such as Mollie checkout, where a payment webhook can also trigger submission processing.
- **Queue retries.** A retry can repeat actions that succeeded before the job failed. Check Freeform’s logs and the receiving app before retrying a partially completed job.
