<?php

namespace potrans\translator;

use Gettext\Translation;
use Google\ApiCore\ApiException;
use Google\ApiCore\ApiStatus;
use Google\Cloud\Translate\V3\Client\TranslationServiceClient;
use Google\Cloud\Translate\V3\TranslateTextRequest;

class GoogleTranslator extends TranslatorAbstract {
	/** HTML tag or comment */
	private const TAG = '<(?:!--.*?--|/?[a-z][^>]*)>';

	/** Punctuation joined with the following or previous text */
	private const OPENING = '(\[{"\'„“‚‘«¿¡「（';
	private const CLOSING = ')\]}"\'“”‘’».,;:!?…、。，．！？：；）」';

	private TranslationServiceClient $translationServiceClient;
	private string $location;
	private string $project;

	public function __construct(
		TranslationServiceClient $translationServiceClient,
		string $project,
		string $location,
	) {
		$this->translationServiceClient = $translationServiceClient;
		$this->project = $project;
		$this->location = $location;
	}

	/**
	 * @throws ApiException
	 * @throws RateLimitException
	 */
	public function getTranslation(Translation $sentence): string {
		$text = $sentence->getOriginal();
		$isHtml = preg_match('~</?[a-z][^>]*>|&(?:[a-z][a-z0-9]*|#\d+|#x[0-9a-f]+);~i', $text) === 1;

		if (str_contains(trim($text), "\n")) {
			$translation = $this->translateLines($text, $isHtml);
		} elseif ($isHtml) { // HTML mode protects tags and entities
			$translation = $this->decodeAddedEntities($text, $this->request($text, 'text/html'));
		} else {
			$translation = $this->request($text, 'text/plain');
		}

		return $this->keepOuterWhitespace($translation, $text);
	}

	/**
	 * Translate text with more lines, the API keeps line breaks and indentation only in the <pre> element
	 */
	private function translateLines(string $text, bool $isHtml): string {
		$html = $isHtml ? $text : htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');

		// Placeholders are often translated in the <pre> element, tags are skipped because of placeholders in attributes
		$placeholders = [];
		$protected = preg_replace_callback(
			'~(?i:' . self::TAG . ')(*SKIP)(*FAIL)|(?:(?<=(?<before>[' . self::OPENING . '])))?(?:' . self::PLACEHOLDERS . ')(?=(?<after>[' . self::CLOSING . '])?)~su',
			function (array $match) use (&$placeholders): string {
				$placeholders[] = [$match[0], ($match['before'] ?? '') !== '', ($match['after'] ?? '') !== ''];
				return sprintf('<span class="notranslate" data-potrans="%d">%s</span>', count($placeholders) - 1, $match[0]);
			},
			$html,
		) ?? throw new \RuntimeException('Unable to read the text: ' . preg_last_error_msg());

		$translation = $this->request('<pre>' . $protected . '</pre>', 'text/html');
		$translation = preg_replace('~^\s*<pre>(.*)</pre>\s*$~s', '$1', $translation) ?? $translation;
		$translation = $isHtml
			? $this->decodeAddedEntities($text, $translation)
			: html_entity_decode($translation, ENT_QUOTES | ENT_HTML5, 'UTF-8');

		// French has spaces inside quotes and before some punctuation
		$isFrench = preg_match('~^fr\b~i', $this->to) === 1;
		$opening = $isFrench ? str_replace('«', '', self::OPENING) : self::OPENING;
		$closing = $isFrench ? str_replace(['»', ';', ':', '!', '?'], '', self::CLOSING) : self::CLOSING;

		// Put placeholders back without spaces which the API adds between them and punctuation
		$translation = preg_replace_callback(
			'~(?<before>(?<=[' . $opening . ']) +)?<span\b[^>]*\bdata-potrans="(?<number>\d+)"[^>]*>.*?</span>(?<after> +(?=[' . $closing . ']))?~su',
			function (array $match) use ($placeholders): string {
				[$placeholder, $joinedBefore, $joinedAfter] = $placeholders[(int) $match['number']] ?? ['', false, false];
				return ($joinedBefore ? '' : $match['before']) . $placeholder . ($joinedAfter ? '' : $match['after'] ?? '');
			},
			$translation,
		) ?? throw new \RuntimeException('Unable to read the translation: ' . preg_last_error_msg());

		// The API also adds spaces between tags and punctuation
		if (preg_match('~> +[.,;:!?]~', $text) !== 1) {
			$translation = preg_replace($isFrench ? '~(?<=>) +(?=[.,])~' : '~(?<=>) +(?=[.,;:!?])~', '', $translation) ?? $translation;
		}

		return $translation;
	}

	/**
	 * @throws ApiException
	 * @throws RateLimitException
	 */
	private function request(string $text, string $mimeType): string {
		// Prepare the request
		$request = new TranslateTextRequest();
		$request->setParent(TranslationServiceClient::locationName($this->project, $this->location));
		$request->setContents([$text]);
		$request->setMimeType($mimeType);
		$request->setTargetLanguageCode($this->to);
		$request->setSourceLanguageCode($this->from);

		// Make the API call
		try {
			$response = $this->translationServiceClient->translateText($request);
		} catch (ApiException $e) {
			throw $e->getStatus() === ApiStatus::RESOURCE_EXHAUSTED ? RateLimitException::from($e) : $e;
		}

		return $response->getTranslations()[0]->getTranslatedText();
	}

	/**
	 * Decode quotes and ampersands escaped by the API, entities used in the original are kept
	 */
	private function decodeAddedEntities(string $original, string $translation): string {
		foreach (['&#39;' => "'", '&quot;' => '"', '&amp;' => '&'] as $entity => $character) {
			if (!str_contains($original, $entity)) {
				$translation = str_replace($entity, $character, $translation);
			}
		}

		return $translation;
	}
}
