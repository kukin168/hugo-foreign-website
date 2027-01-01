<?php
/**
 * Server-side AI provider adapter.
 *
 * @package KUKIN_AI_Marketing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provider-neutral generation interface.
 */
interface KUKIN_AI_Marketing_Provider {
	/**
	 * Generate text from a prompt.
	 *
	 * @param string $prompt Prompt text.
	 * @return string|WP_Error
	 */
	public function generate( $prompt );
}

/**
 * Gemini Developer API adapter.
 *
 * The API key is read only on the server and sent in the x-goog-api-key
 * request header. It is never added to the URL, response, or log output.
 */
final class KUKIN_AI_Marketing_Gemini_Provider implements KUKIN_AI_Marketing_Provider {

	const DEFAULT_MODEL = 'gemini-3.5-flash-lite';
	const API_BASE      = 'https://generativelanguage.googleapis.com/v1beta/models/';

	/**
	 * Generate text with Gemini.
	 *
	 * @param string $prompt Prompt text.
	 * @return string|WP_Error
	 */
	public function generate( $prompt ) {
		$settings = get_option( KUKIN_AI_Marketing_Admin::OPTION_NAME, array() );
		$api_key  = isset( $settings['gemini_api_key'] ) && is_string( $settings['gemini_api_key'] )
			? trim( $settings['gemini_api_key'] )
			: '';

		if ( '' === $api_key ) {
			return new WP_Error(
				'kukin_gemini_missing_key',
				__( 'Gemini API key is not configured in AI Marketing settings.', 'kukin-ai-marketing' )
			);
		}

		if ( ! is_string( $prompt ) || '' === trim( $prompt ) ) {
			return new WP_Error(
				'kukin_gemini_empty_prompt',
				__( 'A non-empty prompt is required.', 'kukin-ai-marketing' )
			);
		}

		$model = self::DEFAULT_MODEL;
		$url   = self::API_BASE . rawurlencode( $model ) . ':generateContent';

		$body = array(
			'contents' => array(
				array(
					'role'  => 'user',
					'parts' => array(
						array( 'text' => $prompt ),
					),
				),
			),
			'generationConfig' => array(
				'temperature'      => 0.5,
				'maxOutputTokens'  => 8192,
				'responseMimeType' => 'application/json',
			),
		);

		$response = wp_remote_post(
			$url,
			array(
				'timeout'     => 60,
				'redirection' => 0,
				'headers'     => array(
					'Content-Type'  => 'application/json; charset=utf-8',
					'x-goog-api-key' => $api_key,
				),
				'body'        => wp_json_encode( $body ),
				'data_format' => 'body',
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'kukin_gemini_transport_error',
				__( 'Gemini could not be reached. Check the server connection and try again.', 'kukin-ai-marketing' )
			);
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$response_body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $status_code < 200 || $status_code >= 300 ) {
			// Do not return raw provider responses: they may contain request details.
			$message = __( 'Gemini returned an API error. Check the provider settings and API usage limits.', 'kukin-ai-marketing' );

			if ( 401 === $status_code || 403 === $status_code ) {
				$message = __( 'Gemini authentication was rejected. Check the configured API key and its permissions.', 'kukin-ai-marketing' );
			} elseif ( 429 === $status_code ) {
				$message = __( 'Gemini usage limit reached. Wait before trying again.', 'kukin-ai-marketing' );
			}

			return new WP_Error( 'kukin_gemini_api_error', $message, array( 'status' => $status_code ) );
		}

		if (
			! is_array( $response_body ) ||
			empty( $response_body['candidates'][0]['content']['parts'] ) ||
			! is_array( $response_body['candidates'][0]['content']['parts'] )
		) {
			return new WP_Error(
				'kukin_gemini_invalid_response',
				__( 'Gemini returned an empty or unsupported response.', 'kukin-ai-marketing' )
			);
		}

		$finish_reason = isset( $response_body['candidates'][0]['finishReason'] ) ? $response_body['candidates'][0]['finishReason'] : '';
		if ( 'MAX_TOKENS' === $finish_reason ) {
			return new WP_Error(
				'kukin_gemini_output_truncated',
				__( 'Gemini reached its response-length limit before finishing the bilingual result. Please try again.', 'kukin-ai-marketing' )
			);
		}

		$text_parts = array();
		foreach ( $response_body['candidates'][0]['content']['parts'] as $part ) {
			if ( isset( $part['text'] ) && is_string( $part['text'] ) ) {
				$text_parts[] = $part['text'];
			}
		}

		$output = trim( implode( "\n", $text_parts ) );
		if ( '' === $output ) {
			return new WP_Error(
				'kukin_gemini_empty_response',
				__( 'Gemini did not return text content. Try adjusting the prompt.', 'kukin-ai-marketing' )
			);
		}

		return $output;
	}
}
