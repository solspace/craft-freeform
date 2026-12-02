# Question CAPTCHA

Freeform shows one security question on the final page of a form and checks the answer on your Craft server. Setup only requires a prompt and its accepted answers.

## Set up the integration

1. Open **Security Questions** and add at least one prompt. You can click **Sample questions** to start with five editable examples.
2. Enter the accepted answers for each prompt, separated by commas.
3. Choose whether the integration should be **Enabled by default**, then click **Save**.
4. Open your form in the builder and select **Integrations → CAPTCHAs → Question**. Enable the integration and save the form. You can replace the default list on individual forms.
5. Test a correct answer and an incorrect answer to check the form and your failure settings.

## Setup help and settings

<details>
<summary>Write questions and accepted answers</summary>

Choose short questions with clear answers. Add alternate spellings or a written number when both are valid. Freeform ignores capitalization and spaces at either end of an answer.

**Sample questions** appends missing prompts. When a matching question already accepts the sample’s numeric answer, Freeform adds any missing word forms to that row and keeps the existing answers. The original sample prompts are translated for English, German, French, Italian, and Dutch visitors. Each sample accepts digits and the written number in all five languages.

</details>

<details>
<summary>Choose failure settings</summary>

- **Display Error Message** lets the visitor try again. Enter a custom message in **Error Message**.
- **Send to Spam Folder** marks submissions with incorrect or missing answers as spam.

</details>

<details>
<summary>Use a custom headless frontend</summary>

Display the prompt in the form’s CAPTCHA metadata. Submit a JSON string containing the visitor’s answer and the metadata’s challenge token, using the CAPTCHA name from the same metadata.

</details>
