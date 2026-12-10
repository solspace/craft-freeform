Send Freeform submissions to Tripleseat as new leads.

Enter your Tripleseat public API key, location ID, and lead source ID in the connection settings. You can use an environment variable for the public key. For a shared form that serves multiple venues, create a connection per Tripleseat location. In the form builder, enable those connections and add a condition to each one that matches the intended venue.

Map the contact details and any event details in the form builder. A guest count of `100–150` is sent as `150`, and `200+` is sent as `200`. Freeform appends the original guest-count selection to Tripleseat’s Additional Information field.

If Tripleseat requires consent to its data collection policy, map **Data Collection Consent** to a consent checkbox on your Freeform form. Leave the checkbox unchecked by default and use an affirmative checked value such as `yes` (Freeform’s default) or `1`. Freeform only sends consent when the submitted value is affirmative.
