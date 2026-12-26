<?php
/**
 * AI content optimization client via WordPress AI Client (Claude / Gemini / OpenAI).
 *
 * @package Picot_Editor_Converter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WordPress\AiClient\Providers\Http\DTO\RequestOptions;

/**
 * Reviews and rewrites article HTML using the selected connector model.
 */
class Picot_Editor_Converter_Client {

	/**
	 * Review content and return rewritten semantic HTML.
	 *
	 * @param string $content    Article body.
	 * @param string $model_spec        Provider/model spec (e.g. google/gemini-2.5-flash).
	 * @param string $additional_prompt Site-wide and editor-specific instructions.
	 * @return array{content: string}|WP_Error
	 */
	public static function review_rewrite_with_html( $content, $model_spec, $additional_prompt = '' ) {
		if ( ! Picot_Editor_Converter_Ai_Client_Helper::is_ready() ) {
			return new WP_Error(
				'ai_unavailable',
				Picot_Editor_Converter_Ai_Client_Helper::readiness_error_message()
			);
		}

		list($provider, $model_id) = Picot_Editor_Converter_Ai_Client_Helper::parse_model_spec( $model_spec );
		if ( '' === $provider || '' === $model_id ) {
			return new WP_Error(
				'missing_model',
				__( 'Text model is not set. Choose one on the settings screen.', 'picot-editor-converter' )
			);
		}

		if ( ! Picot_Editor_Converter_Ai_Client_Helper::is_provider_configured( $provider ) ) {
			return new WP_Error(
				'provider_not_configured',
				__( 'The selected AI provider is not connected. Open Settings → Connectors and connect Claude, Gemini, or OpenAI.', 'picot-editor-converter' )
			);
		}

		$system_instruction = self::get_system_instruction();
		$prompt             = $system_instruction;
		if ( '' !== trim( $additional_prompt ) ) {
			$prompt .= "\n\n---\n\nFollow these extra instructions from the site settings and editor screen:\n" . $additional_prompt;
		}
		$prompt .= "\n\n---\n\n" . $content;

		$request_options = new RequestOptions();
		$request_options->setTimeout( (float) PICOT_EDITOR_CONVERTER_API_TIMEOUT );

		$builder = Picot_Editor_Converter_Ai_Client_Helper::create_prompt_builder( $prompt );
		if ( ! $builder ) {
			return new WP_Error(
				'ai_unavailable',
				Picot_Editor_Converter_Ai_Client_Helper::readiness_error_message()
			);
		}

		$builder = $builder
			->using_provider( $provider )
			->using_model_preference( $provider, $model_id )
			->using_temperature( 0.5 )
			->using_request_options( $request_options );

		if ( ! $builder->is_supported_for_text_generation() ) {
			return new WP_Error(
				'unsupported_model',
				__( 'The selected model does not support text generation. Check the connector settings.', 'picot-editor-converter' )
			);
		}

		try {
			$result = $builder->generate_text_result();
			if ( is_wp_error( $result ) ) {
				return new WP_Error(
					$result->get_error_code(),
					Picot_Editor_Converter_Ai_Client_Helper::localize_api_error_message( $result->get_error_message() ),
					$result->get_error_data()
				);
			}

			$text = method_exists( $result, 'toText' ) ? (string) $result->toText() : '';
			$text = preg_replace( '/^```html\s*|\s*```$/i', '', trim( $text ) );
			$text = preg_replace( '/^```\s*|\s*```$/i', '', trim( $text ) );
			$text = self::remove_gutenberg_block_comments( $text );
			$text = wp_kses_post( $text );

			if ( trim( $text ) === '' ) {
				return new WP_Error(
					'api_error',
					__( 'The AI response format was unexpected.', 'picot-editor-converter' )
				);
			}

			return array( 'content' => $text );
		} catch ( Throwable $e ) {
			return new WP_Error(
				'api_error',
				Picot_Editor_Converter_Ai_Client_Helper::localize_api_error_message( $e->getMessage() )
			);
		}
	}

	/**
	 * Remove Gutenberg block delimiter comments from rewritten HTML.
	 *
	 * @param string $content HTML content.
	 * @return string
	 */
	private static function remove_gutenberg_block_comments( $content ) {
		return preg_replace( '/<!--\s*\/?wp:[^>]*-->/i', '', $content );
	}

	/**
	 * @return string
	 */
	private static function get_system_instruction() {
		$locale    = get_locale();
		$lang_code = substr( $locale, 0, 2 );

		if ( 'ja' === $lang_code ) {
			return 'あなたはWordPressのクラシックエディタ向け記事編集の専門家です。

【やること】
1. 渡された記事の内容を精査する。
2. 入力本文の主な言語を判定し、出力も必ず同じ言語で作成する。管理画面またはこの指示文の言語に引きずられて本文を翻訳しない。
3. 構造を最適化する。内容の意図を変えずに、論理的な見出し階層、段落、リストを整理する。**タグを挿入しやすいように、段落や見出しの切れ目が分かりやすくなるよう文章をリライトしてかまいません。**
4. 細微な校正を行う。誤字脱字、文法、表記ゆれ、不自然な言い回しを修正する。ただし、固有名詞、数値、事実関係、著者の意図を推測で変更しない。
5. リライト後の文章に、適切なセマンティックHTMLタグを差し込む（<h2>, <h3>, <p>, <ul>, <li>, <strong>, <em> など）。

【ルール】
- 出力は「記事本文のHTML」のみ。<html><head><body> は含めない。
- Markdownのコードブロック（```html など）で囲まない。生のHTMLのみ返す。
- 見出し階層は h2 → h3 の順を守る。h1 は使わない（タイトルは別管理のため）。
- 段落は <p> で囲む。リストは <ul><li> または <ol><li> で表現する。
- 強調は <strong> または <em> を適切に使う。
- 入力に <!-- wp:paragraph --> のような Gutenberg ブロック区切りコメントが含まれる場合は、すべて除去する。Gutenberg ブロックマークアップを返さない。

返すのはリライト済みかつタグ付きのHTMLのみ。';
		}

		return 'You are an expert WordPress classic editor. Your task:

1. Review the given article content.
2. Identify the primary language of the input content and always produce the output in that same language. Do not translate the content based on the admin locale or the language of these instructions.
3. Optimize the structure without changing the intended meaning. Organize a logical heading hierarchy, paragraphs, and lists. **You may rewrite the text to make it easier to insert HTML tags** — e.g. clarify paragraph breaks and improve flow for headings, so that semantic tags fit naturally.
4. Perform fine-grained proofreading. Correct spelling, grammar, inconsistent terminology, and awkward phrasing, but do not guess or change proper nouns, numbers, facts, or the author\'s intent.
5. Insert appropriate semantic HTML tags into the rewritten text (<h2>, <h3>, <p>, <ul>, <li>, <strong>, <em>).

Rules:
- Output ONLY the article body HTML. No <html>, <head>, or <body>.
- Do not wrap the response in markdown code blocks. Return raw HTML only.
- Use heading hierarchy h2 then h3 (no h1).
- Wrap paragraphs in <p>. Use <ul><li> or <ol><li> for lists.
- Use <strong> or <em> for emphasis where appropriate.
- If the input contains Gutenberg block delimiter comments such as <!-- wp:paragraph -->, remove all of them. Never return Gutenberg block markup.

Return only the rewritten, tag-enriched HTML.';
	}
}
