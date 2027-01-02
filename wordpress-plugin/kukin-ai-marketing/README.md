# KUKIN AI Marketing Lite

Version: 0.5.5

## Purpose

KUKIN AI Marketing Lite is a WordPress-admin workspace for generating bilingual product marketing drafts and managing approved English or Spanish Insights articles. It does not overwrite WooCommerce product fields or ACF product fields.

## Current features

- Gemini provider settings and connection test.
- Product Generator selects a published WooCommerce product by category and keyword.
- Generates English and Spanish marketing copy, SEO metadata, shared language-specific product image ALT values, and AI suggestions requiring review.
- Saves generated copy as an independent WordPress draft. Product data is read only during generation; later editing, copying, publishing, unpublishing and deletion operate on the saved article record.
- Renames Product Copy Drafts to **Article Drafts**, with English Drafts and Spanish Drafts list filters.
- Provides six independent editor panels: English Content Editor, Spanish Content Editor, English SEO, Spanish SEO, Product Images, and AI Suggestions.
- Non-language panels can be hidden and restored through Screen Options. The top-right close control on either language's Content Editor or SEO panel permanently removes both panels for that language from the current article, deletes its title/content/SEO data, and cannot be undone.
- Product Images supports remove-from-article, add-from-Media-Library and drag-to-reorder. Removing an image never deletes the Media Library attachment or changes the source WooCommerce product.
- Each draft row provides Copy and Move actions. Copy creates a new independent draft, duplicates article metadata and image selections, appends COPY (or COPY 2, COPY 3, etc.), and defaults to English Drafts.
- Publishing a draft is the user's approval action. A publishable draft must contain exactly one language and must not retain SEO values for the other language.
- Publishing changes the same WordPress article record from the draft content type to the private Insights content type. English and Spanish Insights have independent admin list filters.
- Published Insights rows show only the last-modified date in the admin list, not the original publication date.
- Published Insights can be copied to drafts, moved between language sections, or unpublished back to the matching language draft list.
- Unpublishing preserves the complete article, metadata and image selections. Deleting a draft uses the WordPress Trash; restoring it returns it to Draft status.
- Exposes published Insights through the read-only REST endpoint `/wp-json/kukin-ai/v1/insights`.

## Hugo integration

The Hugo build workflow calls `scripts/sync_insights.py` to retrieve the published Insights snapshot. The script generates English and Spanish Hugo content files, removes only files previously marked as KUKIN-AI-generated when articles are unpublished, and preserves manually authored Insights content. Article images continue to reference their WordPress Media Library URLs.

The endpoint's 404 response is treated as "plugin not installed yet" so existing Hugo builds remain usable before the plugin is installed. Once the plugin is installed and the endpoint is available, published articles are included in the next Hugo build. Automatic dispatch from the installed KUKIN GitHub Webhook plugin must be verified with a real WordPress staging test; this plugin does not store a second GitHub token.

The existing Hugo workflow continues to handle the build and Hostinger staging/production deployment. A normal branch push deploys staging only. Production deployment remains governed by the existing workflow conditions.

## Safety and data boundaries

- Product data is read-only during generation.
- No post-generation operation writes to WooCommerce or ACF.
- Article copies have new WordPress post IDs and independent post meta.
- Moving a draft between English Drafts and Spanish Drafts does not alter the published Insights export.
- Published content is exposed by the export endpoint; drafts and Trash items are never exported.
- API keys are stored in the WordPress options database. Restrict administrator and database access; never commit real keys to source control.

## Version 0.5.2

- Treats an intentionally empty language content field as deleted instead of falling back to the legacy bilingual body.
- Removes SEO metadata when all fields for a language are cleared, and hides that language's content and SEO panels after saving when no data remains.

- Removes the legacy combined image/SEO metabox so the six dedicated panels are the only editor controls; the image list and Media Library picker use a single set of element IDs.
- Hides the redundant native WordPress title field. The admin article title follows the English editor title when present, otherwise the Spanish editor title; an intentionally blank English title is not repopulated.
- Adds a re-entrancy guard to editor saving and removes the duplicate legacy save handler to reduce nested save operations.
- Preserves the COPY suffix after metadata cloning, so copied article titles remain distinguishable.
- Treats English/Spanish draft lists as organizational buckets, allowing a bilingual draft or copy to move either way without deleting content or SEO fields.
- Adds the Article Drafts and language-separated Insights editorial workflow.
- Adds independent bilingual content and SEO panels, image management, AI suggestions and panel visibility controls.
- Adds independent copy, move, publish, unpublish and Trash/restore behavior.
- Adds the public published-article export contract and Hugo synchronization script.


## Version 0.5.3

- The close control on either language's Content Editor or SEO panel permanently removes both panels for that language on the current article, deletes that language's title, content and SEO metadata, and records a non-restorable per-article removal flag. The other language and all other articles are unaffected.
- Clicking the language-panel close control confirms the destructive action and immediately saves the current draft. Removed language panels are not restored by refresh, reopening the editor, or legacy generated metadata initialization.


## Version 0.5.4

- Registers editor metaboxes through both the generic WordPress hook and the post-type-specific hooks, accepting either WordPress callback signature. This prevents the bilingual content, SEO, Product Images and AI Suggestions panels from being skipped when the generic hook does not supply the expected post object.


## Version 0.5.5

- Article Drafts list now shows only English Drafts, Spanish Drafts and Trash; English Drafts is the default view. The redundant WordPress All and Draft views are removed.
- Insights list now shows only English Insights and Spanish Insights; English Insights is the default view. The redundant All and Published views are removed.
- The Drafts post type's Add New action is labelled **Add Article**. Direct creation of Insights records is disabled; new articles are created in Article Drafts and enter Insights only through the user's Publish action.
- The language close-control script is loaded on both existing-post and new-post editor screens.
- Moving a draft or published Insight between language sections changes only its language bucket/assignment. It does not validate, move, overwrite or delete language content or SEO fields.
- Publishing uses the selected Drafts bucket as the destination language, without inspecting the language of the article text or SEO fields. The user is responsible for choosing the intended language section.
- The public Insights export uses the selected language fields when present and falls back to the preserved source-language content/SEO when the target-language fields are empty, so manual language moves do not silently export an empty article.
- Copying an article clears per-article permanent language-removal flags so the copy is independent of the source article.
- SEO panels remain available for a language that has article content even when its SEO fields are currently blank.
