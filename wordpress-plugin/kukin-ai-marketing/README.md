# KUKIN AI Marketing Lite

Version: 0.2.2

This is the source for the KUKIN WordPress AI Marketing plugin.

## Current foundation

- Adds a private **AI Marketing** menu for administrators.
- Provides a Gemini / OpenAI active-provider selector.
- Stores Gemini and OpenAI API keys in separate settings fields.
- Preserves each stored key when its password field is left blank.
- Adds an **Insights** content workspace inside the AI Marketing menu.
- Stores English and Spanish titles, body content, and SEO metadata separately in each Insight record.
- Keeps dedicated, read-only fields for the original AI output in both languages. These snapshots will be populated by the future generation module.
- Adds editorial stages: Generated, Draft, Edited, Reviewed, Approved, and Published.
- Synchronizes the Published stage with WordPress's deliberate Publish action.
- Keeps the custom post type out of the WordPress front end for now; it is an admin workspace and REST-enabled for a later controlled Hugo integration.
- Includes a server-side Gemini provider adapter using the official Gemini REST `generateContent` endpoint with the `gemini-3.5-flash-lite` default model and the `x-goog-api-key` request header.
- The provider adapter is not yet connected to an admin generation button and has not made a live API request.
- Provider errors are returned as generic messages; raw provider response bodies and API keys are not exposed in the UI.
- Does not yet make AI API requests during normal page loads or save operations.
- Does not modify WooCommerce products or ACF product fields.

## Editorial and publishing safeguards

- New Insights use WordPress draft status unless an administrator deliberately publishes them.
- The editorial stage is separate from the native WordPress post status.
- First-time publication is blocked unless the editorial stage is Approved; WordPress keeps the item as Draft and displays a notice otherwise.
- Existing published Insights can still be edited and updated.
- The Published stage is set when the WordPress post is actually published.
- English and Spanish content are stored in separate metadata fields and do not overwrite one another.
- Original AI output is separate from editable content and is not editable in the current interface.
- The plugin does not automatically publish or deploy the Hugo website.

## Security notes

- Settings are registered through the WordPress Settings API.
- The settings page requires the `manage_options` capability.
- WordPress Settings API nonces are used by the settings form.
- API keys are not rendered back into the page.
- API keys are currently stored in the WordPress options database without application-level encryption. Restrict database and administrator access, and never commit real keys or paste them into source code, GitHub issues, or chat.
- Insight field saves check the WordPress nonce and the current user's post-edit capability.
- Future provider code must not expose keys through REST responses, front-end output, or logs.

## Next stages

1. Test the content workspace on a non-production WordPress staging site.
2. Add provider adapters for Gemini and OpenAI.
3. Add AI generation with original-output preservation.
4. Add bilingual editing assistance and editorial review controls.
5. Add a controlled export/API contract for Hugo, followed by end-to-end staging tests.
