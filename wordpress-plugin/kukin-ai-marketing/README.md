# KUKIN AI Marketing Lite

Version: 0.1.0

This is the source for the KUKIN WordPress AI Marketing plugin.

## Foundation release

- Adds a private **AI Marketing** menu for administrators.
- Provides a Gemini / OpenAI provider selector.
- Provides a password-style API key setting.
- Preserves the stored key when the password field is left blank.
- Does not make AI API requests.
- Does not create, edit, or publish Insights content.
- Does not modify WooCommerce products or ACF product fields.

## Security notes

- Settings are registered through the WordPress Settings API.
- The page requires the `manage_options` capability.
- WordPress Settings API nonces are used by the settings form.
- The API key is not rendered back into the page.
- Do not commit real API keys or paste them into source code, GitHub issues, or chat.

## Planned next stages

1. Add a private Insights content type and editorial workflow.
2. Add provider adapters for Gemini and OpenAI.
3. Add AI generation with original-output preservation.
4. Add bilingual editing and human approval before publishing.
5. Package and test the plugin on a staging WordPress site before production use.
