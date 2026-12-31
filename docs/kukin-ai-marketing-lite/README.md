# KUKIN AI Marketing Lite 1.0

## Scope

This project adds an independent marketing-content area. It must not modify WooCommerce product fields, ACF product fields, existing product URLs, or product category listings.

## Front end

- English section: /insights/
- Spanish section: /es/insights/
- The footer Insights icon follows Instagram, Facebook, and Pinterest.
- The icon reuses the existing circular social-link styles.
- Articles appear only in Insights, never in product catalog listings.
- Existing Hugo SEO metadata output is reused.
- Hiding a menu entry and applying noindex are separate editorial settings.

## Editorial workflow

Generated content is saved as a draft, edited field-by-field or paragraph-by-paragraph, reviewed, approved, and only then published. Keep the original AI output and human-edited version separately. Regenerating one field or paragraph must not overwrite other human-edited fields.

## AI provider design

Use a provider adapter so content workflows do not depend on one vendor. Gemini is the initial test provider; OpenAI is a later selectable provider. API keys remain server-side and must never be committed to this repository or exposed through public REST responses.

Normalize prompt input, generated text, structured output, errors, and usage metadata. Keep provider and model settings configurable.

## Deployment safety

- Develop on kukin-ai-marketing-lite-1.0.
- Do not modify main directly.
- Do not change the existing Hugo production workflow.
- Do not publish AI-generated content without human approval.
- WordPress plugin/backend work is separate from this Hugo repository and must be packaged and tested independently before integration.
