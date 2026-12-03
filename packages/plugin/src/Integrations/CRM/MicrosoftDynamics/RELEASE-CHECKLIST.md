# Dynamics 365 general availability checklist

The proposed production scope is Freeform Pro Lead, Account, and Contact creation in commercial Dynamics 365 environments, including linking a new Contact to an Account. The integration README lists supported fields and setup requirements.

## Live Dataverse verification

Use synthetic data on a local Craft site with the candidate Freeform build and a dedicated commercial Dataverse sandbox. Run the setup and delivery cases first in a clean environment and repeat the relevant cases in a representative customized environment. Record the Freeform version, environment region, expected outcomes, and redacted evidence.

- Configure an Entra application and Dataverse application user with a least-privilege role. Check the connection in Craft and verify the actual Lead and Contact writes using a form submission.
- Submit Lead-only, Contact-only, and dual-mapped forms. Verify standard and custom fields including local and global choices, multi-select, Date Only and User Local dates, explicit false, zero, and omitted blanks. Verify a conditional integration rule skips the expected submission.
- Verify Account-only creation, standalone Contacts, and Contacts linked to either an existing Account or an Account created by the same submission. Read the Contact back from Dataverse and confirm the linked Account ID.
- Change a custom field or choice in Dataverse and refresh the field list in Craft. Verify the refreshed mapping and submit again.
- Publish a duplicate-detection rule and repeat a submission that matches it. Verify the original record count and the Freeform error.
- Cause Contact creation to fail while Lead creation is allowed. Verify the Lead, correlate its ID with Freeform's Integrations Log, and recover only the missing Contact. Verify a Lead rejection leaves the Contact unsent. Exercise the documented timeout recovery using a controlled test with an unknown outcome.
- Verify rejected credentials and secret rotation. Replace the secret for the sandbox application, exercise a fresh authentication attempt, and confirm that delivery resumes after updating Freeform.

## Security sign-off

The implementation uses Entra client credentials, Freeform encrypted settings or environment references for the secret, and process-local token storage. Credentials go to the Entra token endpoint. Bearer tokens are scoped to the configured Dynamics API origin and API path, with redirects disabled. Dataverse failure exceptions retain the HTTP status or numeric transport error, with the request body, authorization header, and upstream error body removed.

Have an engineering reviewer confirm these properties against the candidate build and the CRM security review used for generally available integrations. Verify least-privilege access and the scope of retained data in normal logs, error notifications, and diagnostic exports. Review any transport or logging configuration that differs from the default. Record the reviewer, reviewed revision, and sign-off.

## Release and support

- Have Product and Support confirm the GA production scope and the security-fix process for affected beta and GA users. Record supported versions, who owns triage, where fixes ship, and how customers are notified. Use the existing [vulnerability disclosure channel](https://docs.solspace.com/craft/freeform/v5/guides/security/) for intake.
- After live verification and sign-off, remove the Beta badge from the [public integration guide](https://docs.solspace.com/craft/freeform/v5/integrations/ms-dynamics/), sync the recovery instructions, and publish a changelog entry announcing availability and supported scope.

Proposed support language for approval.

> We accept vulnerability reports for the Dynamics 365 integration through our standard Freeform security process. If a vulnerability affects the integration, we'll publish the fix in a Freeform update for supported versions and identify the affected and fixed versions in the applicable advisory or release notes. This applies to supported Freeform versions that include the beta integration.
