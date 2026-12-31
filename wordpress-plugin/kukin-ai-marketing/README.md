# KUKIN AI Marketing Lite

Version: 0.1.1

This is the source for the KUKIN WordPress AI Marketing plugin.

## Foundation release

- Adds a private **AI Marketing** menu for administrators.
- Provides a Gemini / OpenAI active-provider selector.
- Stores Gemini and OpenAI API keys in separate settings fields.
- Preserves each stored key when its password field is left blank.
- Does not make AI API requests.
- Does not create, edit, or publish Insights content.
- Does not modify WooCommerce products or ACF product fields.

## Security notes

- Settings are registered through the WordPress Settings API.
- The page requires the `manage_options` capability.
- WordPress Settings API nonces are used by the settings form.
- API keys are not rendered back into the page.
- API keys are currently stored in the WordPress options database without application-level encryption. Restrict database and administrator access, and never commit real keys or paste them into source code, GitHub issues, or chat.
- Future provider code must not expose keys through REST responses, front-end output, or logs.

## Planned next stages

1. Add a private Insights content type and editorial workflow.
2. Add provider adapters for Gemini and OpenAI.
3. Add AI generation with original-output preservation.
4. Add bilingual editing and human approval before publishing.
5. Package and test the plugin on a staging WordPress site before production use.
