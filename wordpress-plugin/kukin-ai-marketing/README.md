# KUKIN AI Marketing Lite

Version: 0.5.0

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


## Version 0.4.0

- Converts structured AI output into readable English and Spanish editorial content in the main WordPress editor; raw JSON is no longer inserted into the article body.
- Uses a more editorial prompt that considers buyer intent, product applications and useful purchasing guidance.
- Allows AI to propose potentially useful product features and supplier services, while keeping unsupported proposals in a clearly labeled review-notes area.
- Keeps SEO title, description, keywords and image ALT suggestions in separate editable English and Spanish fields.
- Displays source product images in generated drafts.
- Preserves original structured AI output privately for traceability.
- Adds product category and keyword filters to the product selector.
- Generated copy remains a private draft and does not modify WooCommerce or ACF product data.


## Version 0.4.1

## Version 0.4.2

- Requests JSON-formatted output from Gemini and increases the response budget for bilingual product copy.
- Extracts JSON even when the provider adds surrounding formatting.
- Accepts valid bilingual main copy when optional SEO, keyword, short-copy or ALT values are blank, deriving safe fallbacks instead of rejecting the entire result.
- Reports invalid JSON, missing bilingual main copy and provider output truncation with clearer messages.
- Keeps the shared product-level English and Spanish image ALT fields.

- Adds a selectable marketing image gallery to each product-copy draft.
- Loads the original WooCommerce product images into the draft; administrators can remove individual images from the draft without deleting the original product images or Media Library attachments.
- Allows additional images to be selected from the WordPress Media Library.
- Supports drag-and-drop ordering of selected images.
- Stores attachment IDs so image selections remain stable and can be edited again.
- Keeps one shared English and one shared Spanish product-level image ALT field for all selected images, matching the product-detail-page convention.
- Separates metabox rendering and save handling, and retains nonce and capability checks.
- Does not overwrite WooCommerce or ACF product data.


## Version 0.5.0 — Article Drafts and language-separated Insights workflow

- Renames the Product Copy Drafts workspace to Article Drafts.
- Adds six independent editor panels: English Content, Spanish Content, English SEO, Spanish SEO, Product Images, and AI Suggestions. Panels can be hidden and restored through WordPress Screen Options; hiding a panel does not delete its data.
- Migrates the existing bilingual v0.4.x editor content into separate English and Spanish editor fields when opened and saved.
- Keeps the product generator's new bilingual drafts in English Drafts by default.
- Adds independent draft language lists and per-article Copy / Move actions.
- Copy creates a separate draft record, duplicates its editorial metadata and image selections, appends COPY (with a numeric suffix for subsequent copies), and defaults the copy to English Drafts.
- Publishing a draft is the approval action. A draft must contain exactly one language and must not retain the other language's SEO fields; the published post is moved into the private Insights content type.
- Published Insights can be copied to drafts, moved between language sections, or unpublished back into the matching language draft list.
- Restoring a trashed article returns it to Draft status.
- Adds a read-only public REST export containing published Insights only, separated by language, for the planned Hugo synchronization.
- The public export endpoint is `/wp-json/kukin-ai/v1/insights`.
- Does not change WooCommerce product or ACF fields.
- Hugo synchronization and automatic repository dispatch are not included in this version and must be completed and tested before production publishing is enabled.
