# Setup Guide

Track completed **AJAX submissions** with [Google Tag Manager](https://tagmanager.google.com/). Freeform pushes the event to the data layer. A GTM tag and trigger send it to Google Analytics or another destination.

## Setup Instructions

### 1. Enable Google Tag Manager inside Freeform

- To use an existing GTM container, leave **Container ID** blank. To have Freeform load the container, enter its ID, such as `GTM-XXXXXX`.
- Set a default **Event Name**, if desired. Turn on **Enabled by default** if you want it enabled on forms by default, then save.

### 2. Configure the Form

In the form builder, turn on **Use AJAX** under **Settings → Processing**. Under **Integrations → Google Tag Manager**, confirm the integration is enabled and set the **Event Name**, then save. When the event name is blank, Freeform uses `form-submission`.

### 3. Map Event Parameters

In the form builder's **Integrations → Google Tag Manager** panel, use **Event Parameters** to map custom parameter names to fields. For example:

| Parameter name | Form field |
| --- | --- |
| `insurance_type` | Insurance Type |
| `office_location` | Office Location |

`form_name` is included automatically using the form's configured name. Mappings are specific to each form and remain connected when a field handle changes.

Only explicitly mapped choice, numeric, and hidden fields are included. Text, Textarea, Email, Phone, address-like free-text fields, and uploads are not available for mapping. Never map personal data, including personal information stored in hidden fields or option values. Multiple selected values are joined with a comma and space; mapped strings are limited to 100 characters. Missing or unsupported mappings are omitted.

Freeform obtains mapped values from the submitted server-side values, including earlier pages of a multi-page form. It does not read the reset form controls after success. Previously mapped parameters that are absent from the next tracked submission are cleared with `null`, so GTM does not reuse an earlier submission's selections.

### 4. Configure Google Tag Manager

Freeform pushes an event to `window.dataLayer`; this does not, by itself, send a GA4 event.

- In GTM, create a **Custom Event** trigger matching the Freeform **Event Name**, such as `generate_lead`.
- Configure a **GA4 Event** tag using your existing Google tag and that trigger. Map `form_name` and each custom parameter using data-layer variables with those names.
- Enable this integration only on the forms you intend to track, or use form-specific trigger conditions.
- Test your GTM workspace before publishing its changes.

This integration uses GTM. A site using only a direct `gtag.js` installation needs its own event listener or an existing GTM setup; Freeform does not install a second Google tag automatically.

### 5. Submission Timing and Testing

Events are emitted only after a completed, successful AJAX submission. Intermediate pages, validation errors, failed requests, pending actions, duplicate submissions, and submissions identified as spam do not produce the completion event. Repeated notifications for the same submission are deduplicated within the page, including when both legacy and current Freeform tracking handlers are present.

The data layer contains the configured event name, `form_name`, mapped parameters, form metadata, and the submission ID when available. **Submission tokens are no longer included.** No complete set of submission answers is copied into the data layer.

Use GTM **Preview / Tag Assistant** and GA4 **DebugView**, or inspect the outgoing GA4 collection requests in the browser's Network panel. Test one accepted submission and confirm one GA4 event, then test validation failure and confirm none. Also check multi-page forms and any existing custom tracking scripts for additional event sources.

See Google’s [Tag Assistant preview and troubleshooting guide](https://support.google.com/tagmanager/answer/6107056) for more on testing a draft container before publishing.

### Advanced Customization

The existing `freeform-gtm-data-layer-push` hook remains available for developers. It runs once for an eligible submission, before the data-layer push:

```js
document.addEventListener('freeform-gtm-data-layer-push', function (event) {
    event.payload.campaign = 'summer';
});
```

Only add non-personal values. Do not read selections from the reset form here; use the native mappings. Calling `event.preventDefault()` suppresses Freeform's push for that submission.

---

<small>Do you need more from this integration? Is the integration you're looking for not here? Solspace offers [custom software development services](https://docs.solspace.com/support/custom-development/) to build any feature or change you need.</small>
