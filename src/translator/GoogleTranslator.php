<?php

namespace potrans\translator;

use Gettext\Translation;
use Google\ApiCore\ApiException;
use Google\ApiCore\ApiStatus;
use Google\Cloud\Translate\V3\Client\TranslationServiceClient;
use Google\Cloud\Translate\V3\TranslateTextRequest;

class GoogleTranslator extends TranslatorAbstract {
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

		// Prepare the request
		$request = new TranslateTextRequest();
		$request->setParent(TranslationServiceClient::locationName($this->project, $this->location));
		$request->setContents([$text]);
		$request->setMimeType($isHtml ? 'text/html' : 'text/plain'); // HTML mode protects tags and entities
		$request->setTargetLanguageCode($this->to);
		$request->setSourceLanguageCode($this->from);

		// Make the API call
		try {
			$response = $this->translationServiceClient->translateText($request);
		} catch (ApiException $e) {
			throw $e->getStatus() === ApiStatus::RESOURCE_EXHAUSTED ? RateLimitException::from($e) : $e;
		}

		$translation = $response->getTranslations()[0]->getTranslatedText();

		return $isHtml ? $this->decodeAddedEntities($text, $translation) : $translation;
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
